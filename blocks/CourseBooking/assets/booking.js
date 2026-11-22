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

// A new number of attendees takes effect right away: the form goes to the
// server with the button that only changes the number, so all entries
// stay. Without JavaScript the button is there to press.
for (const select of document.querySelectorAll('select[data-events-count]')) {
  // Also a button outside the form that belongs to it by its attribute form.
  const button = [...(select.form?.elements ?? [])].find((element) => element.matches('button[data-events-recount]'));

  if (!(button instanceof HTMLButtonElement)) {
    continue;
  }

  button.hidden = true;
  select.addEventListener('change', () => select.form?.requestSubmit(button));
}
