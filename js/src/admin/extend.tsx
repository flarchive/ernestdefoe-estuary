import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import SourcesSetting from './components/SourcesSetting';

/* Every setting. The defaults live in extend.php (Extend\Settings), not here. */
export default [
  new Extend.Admin()
    .customSetting(() => <SourcesSetting />, 100)
    .setting(
      () => ({
        setting: 'ernestdefoe-estuary.per_page',
        type: 'number',
        min: 1,
        max: 50,
        label: app.translator.trans('ernestdefoe-estuary.admin.settings.per_page'),
        help: app.translator.trans('ernestdefoe-estuary.admin.settings.per_page_help'),
      }),
      90
    )
    .setting(
      () => ({
        setting: 'ernestdefoe-estuary.callboard_ended',
        type: 'boolean',
        label: app.translator.trans('ernestdefoe-estuary.admin.settings.callboard_ended'),
        help: app.translator.trans('ernestdefoe-estuary.admin.settings.callboard_ended_help'),
      }),
      80
    ),
];
