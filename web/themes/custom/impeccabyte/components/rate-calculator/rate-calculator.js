/**
 * @file
 * Estimates one month on each pricing program.
 *
 * The rates come from the "Rates and fees" vocabulary through data-rates.
 */
((Drupal, once) => {
  // What an average card costs before the Pro markup: 1.8% + 10¢ a sale.
  // It is an assumption of the estimate, not one of our prices.
  const CARD_COST = { percent: 0.018, each: 0.1 };
  const money = (n) => `$${Math.round(n).toLocaleString('en-US')}`;

  Drupal.behaviors.impeccabyteCalculator = {
    attach(context) {
      once('rate-calculator', '.s-rate-calculator', context).forEach((section) => {
        const rates = JSON.parse(section.dataset.rates);
        const volume = section.querySelector('#rate-volume');
        const ticket = section.querySelector('#rate-ticket');
        const name = {};
        section.querySelectorAll('[data-program]').forEach((row) => {
          name[row.dataset.program] = row.dataset.name;
        });
        const verdict = section.querySelector('[data-verdict]');
        const said = section.querySelector('[data-said]');
        let timer;

        const draw = () => {
          const v = Number(volume.value);
          const t = Number(ticket.value);
          const sales = v / t;
          const proPercent = CARD_COST.percent + rates.pro.percent;
          const proEach = CARD_COST.each + rates.pro.each;
          const costs = {
            simple: v * rates.simple.percent + sales * rates.simple.each + rates.simple.monthly,
            pro: v * proPercent + sales * proEach + rates.pro.monthly,
            cash: rates.cash.monthly,
          };
          const top = Math.max(costs.simple, costs.pro);
          Object.entries(costs).forEach(([name, cost]) => {
            const row = section.querySelector(`[data-program=${name}]`);
            row.querySelector('[data-cost]').textContent =
              name === 'cash' ? `$${cost.toFixed(2)}` : Drupal.t('About @cost', { '@cost': money(cost) });
            row.querySelector('[data-bar]').style.width = `${Math.max(2, (cost / top) * 100)}%`;
            const note = row.querySelector('[data-note]');
            note.textContent = note.dataset.note.replace('[extra]', money(v * rates.cash.percent));
          });
          section.querySelector('[data-volume]').textContent = money(v);
          section.querySelector('[data-ticket]').textContent = money(t);
          volume.setAttribute('aria-valuetext', money(v));
          ticket.setAttribute('aria-valuetext', money(t));

          const gap = Math.abs(costs.simple - costs.pro);
          const less = costs.simple < costs.pro ? [name.simple, name.pro] : [name.pro, name.simple];
          const saved =
            rates.simple.percent - proPercent - (rates.pro.monthly - rates.simple.monthly) / v;
          const cross = (proEach - rates.simple.each) / saved;
          verdict.textContent = `${
            Math.round(gap) < 5
              ? Drupal.t('@simple and @pro cost about the same here.', {
                  '@simple': name.simple,
                  '@pro': name.pro,
                })
              : Drupal.t('@less costs about @gap less than @more here.', {
                  '@less': less[0],
                  '@more': less[1],
                  '@gap': money(gap),
                })
          } ${
            cross > 0 && cross <= 200
              ? Drupal.t(
                  'At this volume, @pro starts to cost less when a typical sale is above about @sale.',
                  { '@pro': name.pro, '@sale': money(cross) },
                )
              : Drupal.t('At this volume, @simple costs less at any sale size shown.', {
                  '@simple': name.simple,
                })
          }`;
          return Drupal.t('@simple, about @a. @cash, @c. @pro, about @b.', {
            '@simple': name.simple,
            '@cash': name.cash,
            '@pro': name.pro,
            '@a': money(costs.simple),
            '@b': money(costs.pro),
            '@c': `$${costs.cash.toFixed(2)}`,
          });
        };
        const change = () => {
          const words = draw();
          clearTimeout(timer);
          timer = setTimeout(() => {
            said.textContent = words;
          }, 600);
        };
        volume.addEventListener('input', change);
        ticket.addEventListener('input', change);
        draw();
      });
    },
  };
})(Drupal, once);
