import app from 'flarum/forum/app';

export type Chip = { key: string; label: string; icon: string; color: string | null; chip: boolean };

/** The filter chips the forum payload carries: sources in the feed the actor could see, in order. */
export function chips(): Chip[] {
  return app.forum.attribute<Chip[]>('estuarySources') || [];
}

/** A server URL as an in-forum path for the router, or the URL itself when it leads elsewhere. */
export function href(url: string): { href: string; external: boolean } {
  const base = app.forum.attribute<string>('baseUrl');

  if (url === base || url.startsWith(base + '/')) {
    return { href: app.forum.attribute<string>('basePath') + url.slice(base.length), external: false };
  }

  return { href: url, external: true };
}
