import Extend from 'flarum/common/extenders';
import Entry from './models/Entry';

/* The model and the feed page (a lazy chunk, fetched when first opened). */
export default [new Extend.Store().add('estuary-entries', Entry), new Extend.Routes().add('estuary', '/feed', () => import('./components/FeedPage'))];
