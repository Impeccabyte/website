/**
 * @file
 * The contents that follow along, the copy and print buttons, and the answers
 * to "Did this help?".
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabyteGuidePage = {
    attach(context) {
      once('guide-page', '.s-guide-page', context).forEach((page) => {
        const links = [...page.querySelectorAll('.s-guide-page__toc a')];
        const heads = links.map((a) => page.querySelector(`#${CSS.escape(decodeURIComponent(a.hash.slice(1)))}`));
        if (links.length) {
          let waiting = false;
          const mark = () => {
            waiting = false;
            let at = 0;
            heads.forEach((head, i) => {
              if (head && head.getBoundingClientRect().top < window.innerHeight * 0.35) at = i;
            });
            links.forEach((a, i) => (i === at ? a.setAttribute('aria-current', 'true') : a.removeAttribute('aria-current')));
          };
          window.addEventListener('scroll', () => {
            if (!waiting) requestAnimationFrame(mark);
            waiting = true;
          }, { passive: true });
          mark();
        }

        const handy = page.querySelector('.s-guide-page__handy');
        if (handy) {
          handy.hidden = false;
          const copy = handy.querySelector('[data-copy]');
          if (navigator.clipboard) {
            copy.addEventListener('click', async () => {
              try {
                await navigator.clipboard.writeText(window.location.href.split('#')[0]);
                copy.textContent = copy.dataset.done;
              } catch (error) {
                copy.hidden = true;
              }
            });
          } else {
            copy.hidden = true;
          }
          handy.querySelector('[data-print]').addEventListener('click', () => window.print());
        }

        const help = page.querySelector('.s-guide-page__help');
        if (help) {
          help.hidden = false;
          const buttons = [...help.querySelectorAll('button')];
          let sent = false;
          buttons.forEach((button) =>
            button.addEventListener('click', () => {
              buttons.forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
              help.querySelector('[role=status]').textContent = button.dataset.thanks;
              // One answer for each visit counts.
              if (!sent) fetch(help.dataset[button.dataset.answer], { method: 'POST' }).catch(() => {});
              sent = true;
            }),
          );
        }
      });
    },
  };
})(Drupal, once);
