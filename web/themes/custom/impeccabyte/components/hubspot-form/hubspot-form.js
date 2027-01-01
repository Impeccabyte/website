/**
 * @file
 * Shows a HubSpot form once it is there, and a way out when it is not.
 */
((Drupal, once) => {
  const WAIT = 15000;

  Drupal.behaviors.impeccabyteHubspotForm = {
    attach(context) {
      once('hubspot-form', '[data-hubspot-form]', context).forEach((box) => {
        const target = box.querySelector('.hs-form-html');
        const late = box.querySelector('.c-hubspot-form__late');
        const timer = setTimeout(() => {
          late.hidden = false;
          late.setAttribute('role', 'status');
          box.classList.add('is-late');
          box.removeAttribute('aria-busy');
        }, WAIT);
        const check = () => {
          const form = target.querySelector('form');
          // HubSpot uses an iframe when it cannot write to the page.
          const frame = target.querySelector('iframe');
          if (frame) frame.title = box.dataset.title;
          if (!form && !frame) return false;
          if (form) {
            // HubSpot calls every form "HubSpot Form" and gives each step an
            // h1. The page has its own.
            form.setAttribute('aria-label', box.dataset.title);
            form.querySelectorAll('h1').forEach((heading) => heading.setAttribute('aria-level', '2'));
          }
          clearTimeout(timer);
          late.hidden = true;
          box.classList.remove('is-late');
          box.classList.add('is-ready');
          box.removeAttribute('aria-busy');
          return true;
        };
        if (!check()) {
          const observer = new MutationObserver(() => check() && observer.disconnect());
          observer.observe(target, { childList: true, subtree: true });
        }
      });
    },
  };
})(Drupal, once);
