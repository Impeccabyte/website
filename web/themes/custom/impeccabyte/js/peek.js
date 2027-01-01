/**
 * @file
 * The "Show" button in a password field.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabytePeek = {
    attach(context) {
      once('peek', '.field-peek > input', context).forEach((input) => {
        const label = input.labels[0]?.textContent.trim() ?? Drupal.t('Password');
        const button = document.createElement('button');
        button.type = 'button';
        const show = (on) => {
          input.type = on ? 'text' : 'password';
          button.textContent = on ? Drupal.t('Hide') : Drupal.t('Show');
          button.setAttribute('aria-label', on ? Drupal.t('Hide @label', { '@label': label.toLowerCase() }) : Drupal.t('Show @label', { '@label': label.toLowerCase() }));
        };
        show(false);
        button.addEventListener('click', () => show(input.type === 'password'));
        // Browsers only offer to save a password from a password field.
        input.form?.addEventListener('submit', () => show(false));
        input.after(button);
      });
    },
  };
})(Drupal, once);
