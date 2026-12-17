import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import LinkButton from 'flarum/common/components/LinkButton';
import type ItemList from 'flarum/common/utils/ItemList';
import type Mithril from 'mithril';

export { default as extend } from './extend';

app.initializers.add('ernestdefoe-estuary', () => {
  // The feed in the sidebar, right under All Discussions (100).
  extend('flarum/forum/components/IndexSidebar', 'navItems', function (items: ItemList<Mithril.Children>) {
    items.add(
      'estuary',
      <LinkButton href={app.route('estuary')} icon="fas fa-water">
        {app.translator.trans('ernestdefoe-estuary.forum.nav')}
      </LinkButton>,
      99
    );
  });
});
