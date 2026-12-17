import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import Icon from 'flarum/common/components/Icon';
import saveSettings from 'flarum/admin/utils/saveSettings';

type Row = { key: string; label: string; icon: string; on: boolean; chip: boolean };

/**
 * The sources: in the feed or not, selected first or not, and their order. Each change saves at once
 * (the setting is one JSON list), so there is no separate Save button to forget.
 */
export default class SourcesSetting extends Component {
  private rows: Row[] = [];
  private saving = false;

  oninit(vnode: any) {
    super.oninit(vnode);
    this.rows = (app.forum.attribute<Row[]>('estuaryAllSources') || []).map((row) => ({ ...row }));
  }

  view() {
    return (
      <div className="Form-group EstuarySources">
        <label>{app.translator.trans('ernestdefoe-estuary.admin.settings.sources_heading')}</label>
        <div className="helpText">{app.translator.trans('ernestdefoe-estuary.admin.settings.sources_help')}</div>
        {this.rows.length ? (
          <ol className="EstuarySources-list">{this.rows.map((row, index) => this.row(row, index))}</ol>
        ) : (
          <p className="EstuarySources-empty">{app.translator.trans('ernestdefoe-estuary.admin.settings.no_sources')}</p>
        )}
        <div className="helpText">{app.translator.trans('ernestdefoe-estuary.admin.settings.home_page_help')}</div>
      </div>
    );
  }

  row(row: Row, index: number) {
    return (
      <li key={row.key} className={'EstuarySources-row' + (row.on ? '' : ' is-off')}>
        <span className="EstuarySources-name">
          <Icon name={row.icon} />
          {row.label}
        </span>
        <label className="checkbox EstuarySources-toggle">
          <input
            type="checkbox"
            checked={row.on}
            disabled={this.saving}
            onchange={(e: Event) => this.set(row, 'on', (e.target as HTMLInputElement).checked)}
          />
          {app.translator.trans('ernestdefoe-estuary.admin.settings.source_on')}
        </label>
        <label className="checkbox EstuarySources-toggle">
          <input
            type="checkbox"
            checked={row.chip}
            disabled={this.saving || !row.on}
            onchange={(e: Event) => this.set(row, 'chip', (e.target as HTMLInputElement).checked)}
          />
          {app.translator.trans('ernestdefoe-estuary.admin.settings.source_chip')}
        </label>
        <span className="EstuarySources-move">
          <Button
            className="Button Button--icon"
            icon="fas fa-arrow-up"
            disabled={this.saving || index === 0}
            aria-label={app.translator.trans('ernestdefoe-estuary.admin.settings.move_up', {}, true)}
            onclick={() => this.move(index, -1)}
          />
          <Button
            className="Button Button--icon"
            icon="fas fa-arrow-down"
            disabled={this.saving || index === this.rows.length - 1}
            aria-label={app.translator.trans('ernestdefoe-estuary.admin.settings.move_down', {}, true)}
            onclick={() => this.move(index, 1)}
          />
        </span>
      </li>
    );
  }

  set(row: Row, field: 'on' | 'chip', value: boolean): void {
    row[field] = value;
    this.save();
  }

  move(index: number, by: number): void {
    const [row] = this.rows.splice(index, 1);
    this.rows.splice(index + by, 0, row);
    this.save();
  }

  save(): void {
    this.saving = true;
    const value = JSON.stringify(this.rows.map(({ key, on, chip }) => ({ key, on, chip })));

    saveSettings({ 'ernestdefoe-estuary.sources': value })
      .then(() => app.alerts.show({ type: 'success' }, app.translator.trans('core.admin.settings.saved_message')))
      .catch(() => {
        // app.request already showed the error alert.
      })
      .finally(() => {
        this.saving = false;
        m.redraw();
      });
  }
}
