/**
 * @file
 * Shows the "added" label on an add to cart button for a moment.
 *
 * A successful add replaces the whole form, and the server marks the new
 * button with `data-neo-cart-added`, carrying the configured label (the
 * `add_to_cart_added` setting). This puts that label on the button, then
 * restores the button's own once ADDED_DURATION has passed. Only the success
 * branch of the response marks the button, so an add that failed never
 * claims to have worked.
 *
 * While the label shows, the button carries `is-neo-cart-added` for themes
 * that want to restyle it too.
 */

const ATTRIBUTE = 'data-neo-cart-added';
const CLASS = 'is-neo-cart-added';

/**
 * How long the label stays, in milliseconds.
 */
export const ADDED_DURATION = 1500;

/**
 * Swaps the label in, and back out after ADDED_DURATION.
 *
 * Commerce prints an `<input type="submit">`, whose label is its value; a
 * theme may print a `<button>`, whose label is its content (an icon, say),
 * which is restored as markup.
 */
export const attachCartAdded = (button: HTMLElement): void => {
  const label = button.getAttribute(ATTRIBUTE);
  button.removeAttribute(ATTRIBUTE);
  if (!label) {
    return;
  }

  const isInput = button instanceof HTMLInputElement;
  const original = isInput ? button.value : button.innerHTML;
  if (isInput) {
    button.value = label;
  }
  else {
    button.textContent = label;
  }
  button.classList.add(CLASS);

  window.setTimeout(() => {
    if (isInput) {
      button.value = original;
    }
    else {
      button.innerHTML = original;
    }
    button.classList.remove(CLASS);
  }, ADDED_DURATION);
};
