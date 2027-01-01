/**
 * @file
 * Sends the sign-up without leaving the page.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabyteSignup = {
    attach(context) {
      once('guide-signup', '.s-guide-signup form', context).forEach((form) => {
        const status = form.querySelector('[role=status]');
        const button = form.querySelector('button');
        form.addEventListener('submit', async (event) => {
          event.preventDefault();
          button.disabled = true;
          status.textContent = '';
          try {
            const answer = await fetch(form.action, {
              method: 'POST',
              headers: { Accept: 'application/json' },
              body: new FormData(form),
            });
            const { ok, text } = await answer.json();
            status.textContent = text;
            if (ok) form.reset();
          } catch (error) {
            status.textContent = Drupal.t('That didn’t go through. Please try again in a few minutes.');
          }
          button.disabled = false;
        });
      });
    },
  };
})(Drupal, once);
