import app from 'flarum/admin/app';
import { extend as flarumExtend } from 'flarum/common/extend';
import BasicsPage from 'flarum/admin/components/BasicsPage';

// Re-exporting `extend` as a named export is what bootExtensions uses
// to discover and apply Admin extenders. The default export is ignored.
import extend from './extend';
export { extend };

// The Home feed can be the forum's home page (Admin → Basics → Home page).
app.initializers.add('ernestdefoe-social-groups', () => {
  flarumExtend(BasicsPage, 'homePageItems', (items) => {
    items.add('sgHomeFeed', { path: '/home-feed', label: app.translator.trans('ernestdefoe-social-groups.admin.home_page_option') });
  });
});
