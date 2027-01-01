/**
 * @file
 * Searches while the visitor types or ticks, without loading the page again.
 *
 * The form works without this script too. Every part of the page that can
 * change is marked with data-finder-part.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabyteFinder = {
    attach(context) {
      once('finder', '[data-finder]', context).forEach((finder) => {
        const form = finder.querySelector('form[role=search]');
        const field = form.querySelector('[type=search]');
        const submit = finder.querySelector('[data-finder-submit]');
        if (submit) submit.hidden = true;
        let timer = 0;
        let latest = 0;

        const address = () => {
          const query = new URLSearchParams();
          new FormData(form).forEach((value, name) => {
            if (value) query.append(name, value);
          });
          const text = query.toString();
          return form.getAttribute('action') + (text ? `?${text}` : '');
        };

        const load = async (url) => {
          latest += 1;
          const mine = latest;
          try {
            const answer = await fetch(url);
            if (!answer.ok) throw new Error(answer.status);
            const page = new DOMParser().parseFromString(await answer.text(), 'text/html');
            if (mine !== latest) return;
            finder.querySelectorAll('[data-finder-part]').forEach((part) => {
              const fresh = page.querySelector(`[data-finder-part="${part.dataset.finderPart}"]`);
              if (fresh) part.innerHTML = fresh.innerHTML;
            });
            window.history.replaceState(null, '', url);
          } catch (error) {
            window.location.assign(url);
          }
        };

        const soon = (wait) => {
          clearTimeout(timer);
          timer = setTimeout(() => load(address()), wait);
        };

        form.addEventListener('submit', (event) => {
          event.preventDefault();
          soon(0);
        });
        field.addEventListener('input', () => soon(350));
        finder.addEventListener('change', (event) => {
          if (event.target.type === 'checkbox') soon(0);
        });
        finder.addEventListener('click', (event) => {
          if (event.metaKey || event.ctrlKey || event.shiftKey) return;
          const group = event.target.closest('[data-finder-link]');
          const clear = event.target.closest('[data-finder-clear]');
          if (!group && !clear) return;
          event.preventDefault();
          if (group) {
            let hidden = form.querySelector('[name=in]');
            if (!hidden) {
              hidden = document.createElement('input');
              hidden.type = 'hidden';
              hidden.name = 'in';
              form.append(hidden);
            }
            hidden.value = group.dataset.finderLink;
            load(address()).then(() => {
              finder.querySelector(`[data-finder-link="${hidden.value}"]`)?.focus();
            });
            return;
          }
          field.value = '';
          finder.querySelectorAll('[type=checkbox]').forEach((box) => {
            box.checked = false;
          });
          field.focus();
          load(address());
        });
      });
    },
  };
})(Drupal, once);
