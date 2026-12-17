import Model from 'flarum/common/Model';
import type User from 'flarum/common/models/User';

/** A blog article (social-group-articles). Most fields are read with attribute(). */
export default class SocialGroupArticle extends Model {
  title() {
    return this.attribute<string>('title');
  }

  slug() {
    return this.attribute<string>('slug');
  }

  status() {
    return this.attribute<string>('status');
  }

  author() {
    return Model.hasOne<User>('author').call(this);
  }
}
