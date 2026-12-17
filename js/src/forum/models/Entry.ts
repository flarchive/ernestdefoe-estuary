import Model from 'flarum/common/Model';
import type User from 'flarum/common/models/User';

export type EntryBadge = { label: string; tone?: 'neutral' | 'good' | 'warn' | 'muted' };

/** One item of the feed (`estuary-entries`): read only, built by its source on the server. */
export default class Entry extends Model {
  source() {
    return Model.attribute<string>('source').call(this);
  }
  type() {
    return Model.attribute<string>('type').call(this);
  }
  title() {
    return Model.attribute<string>('title').call(this);
  }
  url() {
    return Model.attribute<string>('url').call(this);
  }
  excerpt() {
    return Model.attribute<string | null>('excerpt').call(this);
  }
  imageUrl() {
    return Model.attribute<string | null>('imageUrl').call(this);
  }
  context() {
    return Model.attribute<string | null>('context').call(this);
  }
  badges() {
    return Model.attribute<EntryBadge[]>('badges').call(this) || [];
  }
  publishedAt() {
    return Model.attribute('publishedAt', Model.transformDate).call(this);
  }
  user() {
    return Model.hasOne<User | null>('user').call(this);
  }
}
