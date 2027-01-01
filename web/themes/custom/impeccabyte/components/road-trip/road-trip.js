/**
 * @file
 * Drives the van to the chosen town.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabyteRoadTrip = {
    attach(context) {
      once('road-trip', '.s-road-trip', context).forEach((section) => {
        const trip = section.querySelector('.trip');
        const stops = [...section.querySelectorAll('.stop')];
        const cities = [...section.querySelectorAll('.city')];
        const text = section.querySelector('.s-road-trip__text');
        let at = Number(section.dataset.start);
        let distance = at;
        let back = false;
        let count = 0;

        stops.forEach((stop, n) =>
          stop.addEventListener('click', () => {
            const hops = Math.abs(n - at);
            if (!hops) return;
            const turned = n < at !== back;
            back = n < at;
            distance += hops;
            count += 1;
            at = n;
            trip.className = `trip go${count % 2}${back ? ' back' : ''} s-road-trip__trip`;
            trip.style.setProperty('--at', at);
            trip.style.setProperty('--km', distance);
            trip.style.setProperty('--t', `${(1.5 + hops * 0.6).toFixed(1)}s`);
            trip.style.setProperty('--w', turned ? '.3s' : '0s');
            Drupal.impeccabyte.choose(stops, n, 'aria-pressed');
            Drupal.impeccabyte.choose(cities, n);
            text.textContent = stop.dataset.say;
          }),
        );
      });
    },
  };
})(Drupal, once);
