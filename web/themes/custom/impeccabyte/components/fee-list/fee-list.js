/**
 * @file
 * Works out the fee for one sale on Simple.
 *
 * The rates come from the "Rates and fees" vocabulary through data-rates.
 * Percentages are in hundredths of a percent and amounts are in cents, so the
 * sums stay whole numbers.
 */
((Drupal, once) => {
  const usd = (cents) =>
    `${cents < 0 ? '−' : ''}$${(Math.abs(cents) / 100).toLocaleString('en-US', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    })}`;
  const percent = (points) => `${(points / 100).toFixed(2)}%`;

  Drupal.behaviors.impeccabyteFeeList = {
    attach(context) {
      once('fee-list', '.s-fee-list', context).forEach((section) => {
        const rates = JSON.parse(section.dataset.rates);
        const amount = section.querySelector('[data-amount]');
        const extras = [...section.querySelectorAll('[data-extra]')];
        const lines = section.querySelector('[data-lines]');
        const said = section.querySelector('[data-said]');
        let timer;

        const draw = () => {
          const number = parseFloat(amount.value.replace(/[^0-9.]/g, '')) || 0;
          const cents = Math.min(99999999, Math.round(number * 100));
          const way = section.querySelector('[name=fee-way]:checked').value;
          const share = (points) => Math.round((cents * points) / 10000);
          const of = (points) =>
            Drupal.t('@percent of @amount', { '@percent': percent(points), '@amount': usd(cents) });
          const rows = [];

          extras.forEach((box) => {
            const label = box.closest('label');
            label.hidden = !label.dataset.for.split(' ').includes(way);
          });
          if (cents) {
            const base = rates[way];
            const main = share(base.percent);
            if (base.maximum && main > base.maximum) {
              rows.push([
                Drupal.t('@percent, at its @amount maximum', {
                  '@percent': percent(base.percent),
                  '@amount': usd(base.maximum).replace('.00', ''),
                }),
                base.maximum,
              ]);
            } else {
              rows.push([of(base.percent), main]);
            }
            if (base.ours) {
              rows.push([of(base.ours), share(base.ours)]);
            }
            if (base.each) {
              rows.push([Drupal.t('Each payment'), base.each]);
            }
            extras.forEach((box) => {
              const label = box.closest('label');
              if (!box.checked || label.hidden) {
                return;
              }
              const extra = rates[box.value];
              const name = label.textContent.trim();
              rows.push([
                extra.percent ? `${name}, ${percent(extra.percent)}` : name,
                share(extra.percent) + extra.each,
              ]);
            });
          }

          lines.replaceChildren(
            ...rows.map(([name, value]) => {
              const row = document.createElement('div');
              row.className = 'body fr-row';
              [name, usd(value)].forEach((text) => {
                row.appendChild(document.createElement('span')).textContent = text;
              });
              return row;
            }),
          );
          const fee = rows.reduce((sum, [, value]) => sum + value, 0);
          section.querySelector('[data-fee]').textContent = usd(fee);
          section.querySelector('[data-keep]').textContent = usd(cents - fee);
          return Drupal.t('Total fee @fee. You keep @keep.', {
            '@fee': usd(fee),
            '@keep': usd(cents - fee),
          });
        };

        section.querySelector('.fc').addEventListener('input', () => {
          const clean = amount.value.replace(/[^0-9.,]/g, '');
          if (clean !== amount.value) {
            amount.value = clean;
          }
          const words = draw();
          clearTimeout(timer);
          timer = setTimeout(() => {
            said.textContent = words;
          }, 600);
        });
        draw();
      });
    },
  };
})(Drupal, once);
