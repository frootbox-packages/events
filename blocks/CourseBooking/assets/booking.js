/*
 * SPDX-License-Identifier: MIT
 */

// The first attendee starts as the person who books: their names are copied
// into the first attendee until someone changes them there. Without
// JavaScript the names come back filled in after the form was sent.

for (const form of document.querySelectorAll('form[data-events-booking]')) {
  for (const name of ['firstName', 'lastName']) {
    const source = form.elements.namedItem(`booker[${name}]`);
    const target = form.elements.namedItem(`attendees[0][${name}]`);

    if (!(source instanceof HTMLInputElement) || !(target instanceof HTMLInputElement)) {
      continue;
    }

    let copied = target.value === '' || target.value === source.value;

    target.addEventListener('input', () => {
      copied = target.value === '' || target.value === source.value;
    });
    source.addEventListener('input', () => {
      if (copied) {
        target.value = source.value;
      }
    });
  }
}
