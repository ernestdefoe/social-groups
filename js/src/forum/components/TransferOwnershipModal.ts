import app from 'flarum/forum/app';
import FormModal from 'flarum/common/components/FormModal';
import type { IFormModalAttrs } from 'flarum/common/components/FormModal';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Stream from 'flarum/common/utils/Stream';
import extractText from 'flarum/common/utils/extractText';
import Avatar from './common/Avatar';
import { act } from '../utils/http';
import { errorText } from '../utils/errors';

const t = (key: string, params: Record<string, unknown> = {}) => app.translator.trans(`ernestdefoe-social-groups.forum.transfer.${key}`, params);

interface TransferAttrs extends IFormModalAttrs {
  group: any;
}

/**
 * Hands a group or blog to one of its members. The new owner is picked from
 * the group's own member list (by username), never typed freely, and the
 * owner confirms by typing the group's name.
 */
export default class TransferOwnershipModal extends FormModal<TransferAttrs> {
  query = Stream('');
  confirmName = Stream('');
  results: any[] | null = [];
  searching = false;
  chosen: any = null;
  submitting = false;
  private timer: ReturnType<typeof setTimeout> | undefined;
  private asked = '';

  className() {
    return 'TransferOwnershipModal Modal--small';
  }

  title() {
    return t('title');
  }

  content() {
    const group = this.attrs.group;
    const name = group.name() || '';

    return m('.Modal-body', [
      m('p.TransferOwnershipModal-intro', t('intro', { name })),
      this.chosen ? this.chosenRow() : this.picker(),
      this.chosen
        ? [
            m('p.TransferOwnershipModal-keeps', t('keeps', { name, member: this.chosen.attribute('displayName') })),
            m('.Form-group', [
              m('label', { for: 'sg-transfer-confirm' }, t('confirm_label', { name })),
              m('input.FormControl', {
                id: 'sg-transfer-confirm',
                name: 'confirm',
                autocomplete: 'off',
                value: this.confirmName(),
                oninput: (e: InputEvent) => this.confirmName((e.target as HTMLInputElement).value),
              }),
            ]),
          ]
        : null,
      m(
        '.Form-group',
        m(
          Button,
          {
            className: 'Button Button--primary Button--block',
            type: 'submit',
            loading: this.submitting,
            disabled: !this.chosen || this.confirmName().trim().toLowerCase() !== name.trim().toLowerCase(),
          },
          t('submit')
        )
      ),
    ]);
  }

  picker() {
    return m('.Form-group', [
      m('label', { for: 'sg-transfer-search' }, t('search_label')),
      m('input.FormControl', {
        id: 'sg-transfer-search',
        name: 'member',
        autocomplete: 'off',
        placeholder: extractText(t('search_placeholder')),
        value: this.query(),
        oninput: (e: InputEvent) => this.search((e.target as HTMLInputElement).value),
      }),
      this.searching
        ? m(LoadingIndicator, { size: 'small', display: 'block' })
        : this.results === null
          ? m('p.TransferOwnershipModal-empty', t('load_error'))
          : this.query().trim() && !this.results.length
            ? m('p.TransferOwnershipModal-empty', t('no_match'))
            : m(
                'ul.TransferOwnershipModal-results',
                this.results.map((member) =>
                  m(
                    'li',
                    { key: member.id() },
                    m('button.TransferOwnershipModal-member', { type: 'button', onclick: () => this.choose(member) }, [
                      Avatar(
                        { displayName: member.attribute('displayName'), avatarUrl: member.attribute('avatarUrl') },
                        'TransferOwnershipModal-avatar'
                      ),
                      m('span.TransferOwnershipModal-name', member.attribute('displayName')),
                      member.attribute('role') === 'moderator' ? m('span.TransferOwnershipModal-role', t('moderator')) : null,
                    ])
                  )
                )
              ),
    ]);
  }

  chosenRow() {
    const member = this.chosen;

    return m('.Form-group.TransferOwnershipModal-chosen', [
      Avatar({ displayName: member.attribute('displayName'), avatarUrl: member.attribute('avatarUrl') }, 'TransferOwnershipModal-avatar'),
      m('span.TransferOwnershipModal-name', member.attribute('displayName')),
      m(Button, { className: 'Button Button--link', type: 'button', onclick: () => this.choose(null) }, t('change')),
    ]);
  }

  /** Members whose username starts with what was typed; the owner, muted and suspended members can't be chosen. */
  search(value: string) {
    this.query(value);
    clearTimeout(this.timer);
    const query = value.trim();
    if (!query) {
      this.results = [];
      this.searching = false;
      return;
    }

    this.searching = true;
    this.timer = setTimeout(() => {
      this.asked = query;
      app.store
        .find<any[]>('social-group-members', { groupId: this.attrs.group.id(), usernameStartsWith: query, page: { limit: 8 } })
        .then((rows) => {
          if (this.asked !== query) return;
          this.results = rows.filter((row: any) => row.attribute('role') !== 'creator' && !row.attribute('mutedAt') && !row.attribute('suspended'));
        })
        .catch(() => {
          this.results = null;
        })
        .finally(() => {
          if (this.asked === query) this.searching = false;
          m.redraw();
        });
    }, 250);
  }

  choose(member: any) {
    this.chosen = member;
    this.confirmName('');
  }

  onsubmit(e: SubmitEvent) {
    e.preventDefault();
    if (!this.chosen || this.submitting) return;

    this.submitting = true;
    const group = this.attrs.group;
    const member = this.chosen;

    act(member, 'transfer')
      .then(() => app.store.find('social-groups', String(group.id())))
      .then(() => {
        app.alerts.show({ type: 'success' }, t('done', { name: group.name(), member: member.attribute('displayName') }));
        this.hide();
      })
      .catch((err: unknown) => {
        app.alerts.show({ type: 'error' }, errorText(err, t('failed')));
      })
      .finally(() => {
        this.submitting = false;
        m.redraw();
      });
  }

  onremove(vnode: any) {
    clearTimeout(this.timer);
    super.onremove(vnode);
  }
}
