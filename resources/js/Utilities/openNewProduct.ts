/**
 * The "Add product" button of the first-run card opens the inventory with the form of a
 * new product. The request waits in the session storage, not in the URL: Inertia writes
 * its page URL back into the history, so a URL flag would open the form again after
 * Back or a reload. The inventory takes the request once, and only for one minute.
 */
const KEY = "cornertill.openNewProduct";
const MAX_AGE_MS = 60_000;

export function requestOpenNewProduct(): void {
  try {
    sessionStorage.setItem(KEY, String(Date.now()));
  } catch {
    // No session storage: the inventory opens without the form.
  }
}

/** True one time after requestOpenNewProduct(), then false. */
export function takeOpenNewProductRequest(): boolean {
  try {
    const at = Number(sessionStorage.getItem(KEY));
    sessionStorage.removeItem(KEY);
    return at > 0 && Date.now() - at < MAX_AGE_MS;
  } catch {
    return false;
  }
}
