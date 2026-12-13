/** Full-page navigation (e.g. to an OAuth consent page). Isolated so tests can intercept it. */
export const browser = {
  go(url: string): void {
    window.location.assign(url)
  },
}
