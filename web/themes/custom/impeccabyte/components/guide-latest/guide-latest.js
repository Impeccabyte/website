/**
 * @file
 * Filters the newest guides by topic and shows the rest of them.
 *
 * Without this script the links go to the topics and to the guide search.
 */
((Drupal, once) => {
  const FIRST = 6;

  Drupal.behaviors.impeccabyteGuideLatest = {
    attach(context) {
      once('guide-latest', '.s-guide-latest', context).forEach((section) => {
        const chips = [...section.querySelectorAll('.chip')];
        const guides = [...section.querySelectorAll('.thirds > [data-topic]')];
        const count = section.querySelector('[role=status]');
        const more = section.querySelector('.s-guide-latest__more');
        const everything = count?.textContent;
        let all = false;

        const show = (chosen) => {
          const topic = chosen.dataset.topic;
          const found = guides.filter((guide) => !topic || guide.dataset.topic === topic);
          const limit = topic || all ? found.length : FIRST;
          guides.forEach((guide) => {
            guide.hidden = !found.slice(0, limit).includes(guide);
          });
          chips.forEach((chip) => chip.setAttribute('aria-pressed', String(chip === chosen)));
          if (count) count.textContent = topic
            ? Drupal.formatPlural(found.length, '1 guide about @topic', '@count guides about @topic', {
                '@topic': chosen.textContent.toLowerCase(),
              })
            : everything;
          if (more) more.hidden = limit >= found.length;
        };

        chips.forEach((chip) => {
          chip.setAttribute('role', 'button');
          chip.addEventListener('click', (event) => {
            if (event.metaKey || event.ctrlKey || event.shiftKey) return;
            event.preventDefault();
            show(chip);
          });
          chip.addEventListener('keydown', (event) => {
            if (event.key !== ' ') return;
            event.preventDefault();
            show(chip);
          });
        });
        more?.querySelector('a').addEventListener('click', (event) => {
          event.preventDefault();
          all = true;
          show(chips[0]);
          guides[FIRST]?.querySelector('a').focus();
        });
        if (chips.length) show(chips[0]);
      });
    },
  };
})(Drupal, once);
