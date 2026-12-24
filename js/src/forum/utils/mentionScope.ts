import app from 'flarum/forum/app';
import { override } from 'flarum/common/extend';

/**
 * In a private group's editor, core's @-list offers that group's members only.
 *
 * flarum/mentions searches every user on the forum, and a mention of somebody
 * outside a private group is a link that tells them nothing, so offering them
 * would make people think they called somebody. Its user and group sources
 * are shared by every editor on the page, so the narrowing is decided per
 * search: it applies while the focus is inside a registered editor, and
 * nowhere else (the forum's own composer keeps the whole forum).
 */
type Scope = { element: Element; groupId: string; found: Map<string, any[]> };

const scopes = new Set<Scope>();

export function registerMentionScope(element: Element, groupId: string): () => void {
  const scope: Scope = { element, groupId, found: new Map() };
  scopes.add(scope);
  return () => scopes.delete(scope);
}

function activeScope(): Scope | null {
  const focused = document.activeElement;
  if (!focused) return null;
  for (const scope of scopes) if (scope.element.contains(focused)) return scope;
  return null;
}

function members(scope: Scope): any[] {
  const seen = new Map<string, any>();
  scope.found.forEach((users) => users.forEach((u) => seen.set(u.id(), u)));
  return [...seen.values()];
}

export function installMentionScope(): void {
  const reg = (window as any).flarum?.reg;
  const UserMention = reg?.get('flarum-mentions', 'forum/mentionables/UserMention');
  const GroupMention = reg?.get('flarum-mentions', 'forum/mentionables/GroupMention');
  if (!UserMention) return;

  override(UserMention.prototype, 'initialResults', function (this: any, original: () => any[]) {
    const scope = activeScope();
    return scope ? members(scope) : original();
  });

  override(UserMention.prototype, 'search', async function (this: any, original: (typed: string) => Promise<any[]>, typed: string) {
    const scope = activeScope();
    if (!scope) return original(typed);

    const key = typed.toLowerCase();
    if (!scope.found.has(key)) {
      const rows = await app.store
        .find<any[]>('social-group-members', { groupId: scope.groupId, usernameStartsWith: typed, include: 'user', page: { limit: 7 } } as any)
        .catch(() => []);
      scope.found.set(key, (rows as any[]).map((r) => app.store.getById('users', String(r.attribute('userId')))).filter(Boolean));
    }

    return scope.found.get(key)!;
  });

  // Forum groups are not the group's members: none in a private group's list.
  if (GroupMention) {
    override(GroupMention.prototype, 'initialResults', function (this: any, original: () => any[]) {
      return activeScope() ? [] : original();
    });
    override(GroupMention.prototype, 'search', async function (this: any, original: (typed: string) => Promise<any[]>, typed: string) {
      return activeScope() ? [] : original(typed);
    });
  }
}
