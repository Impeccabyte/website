/**
 * @file
 * Opens one trade at a time.
 */
((Drupal, once) => {
  Drupal.behaviors.impeccabyteTrades = {
    attach(context) {
      once('trades', '.s-trades', context).forEach((section) => {
        const trades = [...section.querySelectorAll('.trade')];
        const open = (n) => {
          Drupal.impeccabyte.choose(trades, n);
          trades.forEach((trade, i) => {
            const button = trade.querySelector('button');
            button.setAttribute('aria-expanded', String(i === n));
            button.setAttribute('aria-disabled', String(i === n));
          });
        };
        trades.forEach((trade, i) =>
          trade.querySelector('button').addEventListener('click', () => open(i)),
        );
        // The buildings in the first drawing ask for a trade by number.
        section.addEventListener('impeccabyte:trade', (e) => open(e.detail));
      });
    },
  };
})(Drupal, once);
