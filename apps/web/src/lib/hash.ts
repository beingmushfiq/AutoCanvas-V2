/**
 * Reads parameters from the URL fragment. Email links carry secrets after '#', which browsers
 * never send to servers, so tokens stay out of logs and Referer headers.
 */
export function readHashParams(): URLSearchParams {
  return new URLSearchParams(window.location.hash.replace(/^#/, ''))
}

/** Removes the fragment from the address bar once its secrets have been read. */
export function clearHash(): void {
  window.history.replaceState(
    window.history.state,
    '',
    window.location.pathname + window.location.search,
  )
}
