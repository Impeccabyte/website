/**
 * @file
 * Builds the shop one step at a time.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabyteSteps = {
    attach(context) {
      once('steps-hero', '.s-steps-hero', context).forEach((section) => {
        const buttons = [...section.querySelectorAll('.st5 button')];
        const layers = [...section.querySelectorAll('.lay')];
        const lights = section.querySelector('.s-steps-hero__art');
        const text = section.querySelector('.s-steps-hero__text');
        const last = buttons.length;
        let timer;

        const show = (step) => {
          buttons.forEach((b, i) =>
            b.setAttribute('aria-current', i === step - 1 ? 'step' : 'false'),
          );
          layers.forEach((layer, i) => layer.setAttribute('data-on', String(step > i)));
          lights.classList.toggle('lit', step >= last);
          if (step) text.textContent = buttons[step - 1].dataset.say;
        };
        buttons.forEach((b, i) =>
          b.addEventListener('click', () => {
            clearTimeout(timer);
            show(i + 1);
          }),
        );
        show(last);
        if (Drupal.impeccabyte.calm()) return;
        text.setAttribute('aria-live', 'off');
        show(0);
        Drupal.impeccabyte.whenSeen(lights, () => {
          const next = (step) => {
            show(step);
            if (step < last) timer = setTimeout(() => next(step + 1), 650);
            else text.setAttribute('aria-live', 'polite');
          };
          timer = setTimeout(() => next(1), 650);
        });
      });
    },
  };
})(Drupal, once);
