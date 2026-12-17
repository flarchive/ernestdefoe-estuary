import app from 'flarum/forum/app';
import Page from 'flarum/common/components/Page';
import Button from 'flarum/common/components/Button';
import Link from 'flarum/common/components/Link';
import Icon from 'flarum/common/components/Icon';
import Avatar from 'flarum/common/components/Avatar';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import humanTime from 'flarum/common/helpers/humanTime';
import username from 'flarum/common/helpers/username';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import PageStructure from 'flarum/forum/components/PageStructure';
import type Mithril from 'mithril';
import type Entry from '../models/Entry';
import type { ApiQueryParamsPlural } from 'flarum/common/Store';
import { chips, href, type Chip } from '../sources';

/**
 * `/feed`: everything published, newest first, with a chip per source. The chips selected show;
 * the choice lives in `?type=` so a filtered feed can be linked. Pages are fetched by cursor.
 */
export default class FeedPage extends Page {
  private entries: Entry[] = [];
  private loading = false;
  private next: string | null = null;
  private selected: string[] = [];
  private request = 0;

  oninit(vnode: Mithril.Vnode) {
    super.oninit(vnode);

    const title = app.translator.trans('ernestdefoe-estuary.forum.feed.title', {}, true);
    app.setTitle(title);
    app.history.push('estuary', title);

    const keys = chips().map((chip) => chip.key);
    const asked = String(m.route.param('type') || '')
      .split(',')
      .filter((key) => keys.includes(key));
    this.selected = asked.length ? asked : this.defaults();

    this.load(true);
  }

  private defaults(): string[] {
    const all = chips();
    const chosen = all.filter((chip) => chip.chip).map((chip) => chip.key);

    return chosen.length ? chosen : all.map((chip) => chip.key);
  }

  load(fresh: boolean): void {
    if (fresh) {
      this.entries = [];
      this.next = null;
    }
    if (!this.selected.length) return;

    const request = ++this.request;
    const after = fresh ? null : this.next;
    this.loading = true;

    app.store
      .find<Entry[]>('estuary-entries', {
        filter: { type: this.selected.join(',') },
        // The feed pages by cursor, which the store's own page type doesn't name.
        page: (after ? { after } : {}) as unknown as ApiQueryParamsPlural['page'],
      })
      .then((entries) => {
        // A chip changed while this page was on its way: a newer request owns the list.
        if (request !== this.request) return;
        this.entries = [...this.entries, ...entries];
        this.next = (entries.payload as { meta?: { next?: string | null } })?.meta?.next ?? null;
      })
      .catch(() => {
        // app.request already showed the error alert.
      })
      .finally(() => {
        if (request === this.request) this.loading = false;
        m.redraw();
      });
  }

  view() {
    return (
      <PageStructure className="EstuaryPage" sidebar={() => <IndexSidebar />}>
        <h1 className="EstuaryPage-heading">{app.translator.trans('ernestdefoe-estuary.forum.feed.title')}</h1>
        {this.filters()}
        {this.list()}
        {this.loading ? <LoadingIndicator /> : null}
        {this.next && !this.loading ? (
          <div className="EstuaryPage-more">
            <Button className="Button" onclick={() => this.load(false)}>
              {app.translator.trans('ernestdefoe-estuary.forum.feed.load_more')}
            </Button>
          </div>
        ) : null}
      </PageStructure>
    );
  }

  filters() {
    const all = chips();
    if (all.length < 2) return null;

    const everything = this.selected.length === all.length;

    return (
      <div className="EstuaryFilters" role="group" aria-label={app.translator.trans('ernestdefoe-estuary.forum.feed.filters_label', {}, true)}>
        <button
          type="button"
          className={'EstuaryChip' + (everything ? ' active' : '')}
          aria-pressed={everything ? 'true' : 'false'}
          onclick={() => this.choose(null)}
        >
          {app.translator.trans('ernestdefoe-estuary.forum.feed.all')}
        </button>
        {all.map((chip) => this.chip(chip, everything))}
      </div>
    );
  }

  chip(chip: Chip, everything: boolean) {
    const active = !everything && this.selected.includes(chip.key);

    return (
      <button
        type="button"
        className={'EstuaryChip' + (active ? ' active' : '')}
        style={chip.color ? { '--estuary-accent': chip.color } : undefined}
        aria-pressed={active ? 'true' : 'false'}
        onclick={() => this.choose(chip.key)}
      >
        <Icon name={chip.icon} className="EstuaryChip-icon" />
        {chip.label}
      </button>
    );
  }

  /**
   * "All" selects every source. A chip while all show narrows to that one; otherwise it toggles,
   * and taking away the last one goes back to all.
   */
  choose(key: string | null): void {
    const all = chips().map((chip) => chip.key);

    if (key === null) {
      this.selected = all;
    } else if (this.selected.length === all.length) {
      this.selected = [key];
    } else if (this.selected.includes(key)) {
      const rest = this.selected.filter((other) => other !== key);
      this.selected = rest.length ? rest : all;
    } else {
      this.selected = all.filter((other) => other === key || this.selected.includes(other));
    }

    this.remember();
    this.load(true);
  }

  /** Keep the choice in the address, without a new history entry or a re-route. */
  private remember(): void {
    const defaults = this.defaults();
    const same = defaults.length === this.selected.length && defaults.every((key) => this.selected.includes(key));
    const query = same ? '' : '?type=' + encodeURIComponent(this.selected.join(','));

    window.history.replaceState(window.history.state, '', window.location.pathname + query);
  }

  list() {
    if (!this.entries.length) {
      if (this.loading) return null;
      const filtered = this.selected.length !== chips().length;

      return (
        <p className="EstuaryPage-empty">
          {filtered
            ? app.translator.trans('ernestdefoe-estuary.forum.feed.empty_filtered')
            : app.translator.trans('ernestdefoe-estuary.forum.feed.empty')}
        </p>
      );
    }

    const bySource = new Map(chips().map((chip) => [chip.key, chip]));

    return <ul className="EstuaryList">{this.entries.map((entry) => this.card(entry, bySource.get(entry.source())))}</ul>;
  }

  card(entry: Entry, chip: Chip | undefined) {
    const link = href(entry.url());
    const user = entry.user();
    const image = entry.imageUrl();
    const excerpt = entry.excerpt();
    const context = entry.context();
    const date = entry.publishedAt();

    return (
      <li
        key={entry.id()}
        className={'EstuaryEntry EstuaryEntry--' + entry.source() + (image ? ' EstuaryEntry--image' : '')}
        style={chip?.color ? { '--estuary-accent': chip.color } : undefined}
      >
        <div className="EstuaryEntry-body">
          <div className="EstuaryEntry-kind">
            <span className="EstuaryEntry-type">
              {chip ? <Icon name={chip.icon} /> : null}
              {entry.type()}
            </span>
            {context ? <span className="EstuaryEntry-context">{context}</span> : null}
          </div>
          <h2 className="EstuaryEntry-title">
            <Link href={link.href} external={link.external}>
              {entry.title()}
            </Link>
          </h2>
          {excerpt ? <p className="EstuaryEntry-excerpt">{excerpt}</p> : null}
          <div className="EstuaryEntry-meta">
            {user ? (
              <Link className="EstuaryEntry-author" href={app.route.user(user)}>
                <Avatar user={user} className="Avatar--mini" />
                {username(user)}
              </Link>
            ) : null}
            {date ? <span className="EstuaryEntry-time">{humanTime(date)}</span> : null}
            {entry.badges().map((badge) => (
              <span className={'EstuaryBadge EstuaryBadge--' + (badge.tone || 'neutral')}>{badge.label}</span>
            ))}
          </div>
        </div>
        {image ? (
          <Link className="EstuaryEntry-thumb" href={link.href} external={link.external} tabindex="-1" aria-hidden="true">
            <img src={image} alt="" loading="lazy" decoding="async" />
          </Link>
        ) : null}
      </li>
    );
  }
}
