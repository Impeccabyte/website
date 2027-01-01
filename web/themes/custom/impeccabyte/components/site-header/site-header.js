/**
 * @file
 * Opens and closes the menus.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabyteHeader = {
    attach(context) {
      once('site-header', '.s-site-header', context).forEach((header) => {
        const triggers = [...header.querySelectorAll('[aria-controls]')];
        const scrim = header.querySelector('.scrim');
        const phone = header.querySelector('[aria-controls=menu-phone]');
        const words = { open: phone.textContent, close: phone.dataset.close };
        let open = null;

        const show = (next) => {
          open = next;
          triggers.forEach((trigger) => {
            const on = trigger === open;
            trigger.setAttribute('aria-expanded', String(on));
            document.getElementById(trigger.getAttribute('aria-controls')).hidden = !on;
          });
          scrim.hidden = !open || open === phone;
          phone.textContent = open === phone ? words.close : words.open;
        };
        triggers.forEach((trigger) =>
          trigger.addEventListener('click', () => show(open === trigger ? null : trigger)),
        );
        scrim.addEventListener('click', () => show(null));
        header.addEventListener('keydown', (e) => {
          if (e.key !== 'Escape' || !open) return;
          const trigger = open;
          show(null);
          trigger.focus();
        });
        header.addEventListener('focusout', (e) => {
          if (open && e.relatedTarget && !header.contains(e.relatedTarget)) show(null);
        });
        // A link to a place on the same page leaves the menu open otherwise.
        header.addEventListener('click', (e) => {
          if (open && e.target.closest('a[href]')) show(null);
        });
      });
    },
  };
})(Drupal, once);
