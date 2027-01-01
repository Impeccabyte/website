/**
 * @file
 * Gives the calendar the height it asks for, so it never scrolls inside.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabyteCalendar = {
    attach(context) {
      once('meeting-calendar', '[data-meeting-calendar]', context).forEach((frame) => {
        const { origin } = new URL(frame.src);
        window.addEventListener('message', (event) => {
          if (event.origin !== origin || event.source !== frame.contentWindow) return;
          const height = Number(event.data?.height) + 24;
          // The list of times reports a little more than it has, each time.
          if (height > frame.offsetHeight + 32) frame.style.height = `${Math.ceil(height)}px`;
        });
      });
    },
  };
})(Drupal, once);
