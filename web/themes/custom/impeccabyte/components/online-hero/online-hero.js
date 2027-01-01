/**
 * @file
 * Plays the phone checkout, or shows one screen of it.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabyteOnline = {
    attach(context) {
      once('online-hero', '.s-online-hero', context).forEach((section) => {
        const buttons = [...section.querySelectorAll('.tri li button')];
        const screens = [...section.querySelectorAll('.scr')];
        const status = section.querySelector('[role=status]');
        let timers = [];
        const show = (n) => {
          buttons.forEach((b, i) => b.setAttribute('aria-current', i === n ? 'step' : 'false'));
          Drupal.impeccabyte.choose(screens, n);
        };
        const stop = () => {
          timers.forEach(clearTimeout);
          timers = [];
        };
        const play = () => {
          stop();
          show(0);
          timers = [setTimeout(() => show(1), 2000), setTimeout(() => show(2), 3800)];
        };
        buttons.forEach((button, n) =>
          button.addEventListener('click', () => {
            stop();
            show(n);
            status.textContent = status.dataset.step.replace('[step]', n + 1);
          }),
        );
        section.querySelector('.again').addEventListener('click', () => {
          play();
          status.textContent = status.dataset.playing;
        });
        if (!Drupal.impeccabyte.calm()) {
          Drupal.impeccabyte.whenSeen(section.querySelector('.s-online-hero__art-2'), play);
        }
      });
    },
  };
})(Drupal, once);
