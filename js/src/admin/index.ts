import app from 'flarum/admin/app';
import { extend } from 'flarum/common/extend';
import BasicsPage from 'flarum/admin/components/BasicsPage';

export { default as extend } from './extend';

app.initializers.add('ernestdefoe-estuary', () => {
  // "Feed" as a choice for the home page under Basics; All Discussions stays at /all.
  extend(BasicsPage, 'homePageItems', (items) => {
    items.add('estuary', { path: '/feed', label: app.translator.trans('ernestdefoe-estuary.admin.home_page', {}, true) });
  });
});
