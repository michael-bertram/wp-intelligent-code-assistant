/**
 * Build a URL for this plugin's REST routes.
 *
 * Uses the REST root WordPress advertises in the page head (the
 * <link rel="https://api.w.org/"> tag), so it works on sites in a
 * subdirectory and on plain permalinks, where /wp-json/ does not exist.
 * Falls back to /wp-json/ if the tag is missing.
 *
 * @param {string} route Route under intelligent-code-assistant/v1, without a leading slash.
 * @return {string} Absolute or root-relative URL.
 */
export function pluginRestUrl(route) {
  let root = '/wp-json/';

  if (typeof document !== 'undefined') {
    const link = document.querySelector('link[rel="https://api.w.org/"]');
    if (link && link.href) {
      root = link.href;
    }
  }

  return `${root}${root.endsWith('/') || root.endsWith('=/') ? '' : '/'}intelligent-code-assistant/v1/${route}`;
}
