# Impeccabyte website

Drupal 11.5 on PHP and MariaDB, running locally in Docker.

- Site: http://localhost:8083
- Admin: http://localhost:8083/user/login

## Start and stop

Run these from this folder.

```bash
docker compose up -d
docker compose stop
docker compose exec drupal vendor/bin/drush user:login --uri=http://localhost:8083
```

The last one prints a sign-in link that works once. `docker compose down -v`
deletes the database, so avoid it.

## Where to change things

| To change | Go to |
| --- | --- |
| A page and its sections | Content, then Edit. Add, drag, copy or remove sections. |
| A service | Content, then Edit. Its page, and the cards on other pages, follow. |
| A price that appears in many places | Structure, Taxonomy, Rates and fees |
| A question and answer | Content, filter by Question |
| A device, its type or its brand | Content, filter by Device. Types and brands are under Structure, Taxonomy. |
| Menus | Structure, Menus. Main navigation is the header menu. Footer, Footer legal, Header strip and Header buttons are the rest. |
| A guide | Content, then Edit, or Add content, Guide |
| Guide topics, kinds and "Words worth knowing" | Structure, Taxonomy |
| The guides on the Guides page | Content, edit the page "Guides" |
| Words that service pages, guides, search and sign-up share | Content, Site wording |
| The dashboard link, the HubSpot account and the legal page codes | Content, Site wording |
| The questions in a form | HubSpot |
| Which form a page shows | Content, edit the page, open "HubSpot form" |
| Old addresses that lead to new pages | Configuration, URL redirects |
| The emails for accounts | Configuration, Account settings |
| The text while the site is closed | Configuration, Maintenance mode |
| Footer introduction and disclosures | Content, Blocks |

The GetTerms codes for the policies and the cookie banner are under Content, Site
wording, Legal pages. The banner is on every public page and not in the admin panel.

The favicon is under Appearance, Settings. Its files are `favicon.svg` and
`apple-touch-icon.png` in the theme, and `web/favicon.ico` for older browsers.

Content, Drawings shows every drawing with its name.

To use a shared price in a text, write its key, such as `[rate:simple-online]`.
The price is then always the one under Rates and fees.

People with the Content editor role can do all of this. They cannot change
modules, content types or settings.

## Forms

The quote form, the email sign-up and the meeting calendar come from HubSpot,
and answers go straight there. Drupal stores none of them. To put another form
on a page, add the section "HubSpot form" and paste the form's ID. The form
takes the site's fonts and colors by itself. After someone sends the quote
form, HubSpot opens the page set in the form, which is `/get-a-quote/thank-you`.

Sending a form from a local copy creates a real contact in HubSpot.

## Guides

A guide goes from Draft to Fact check, Ready and Published. People with the
Guide writer role write, people with the Guide reviewer role check, and a Content
editor publishes. Content, Guides to check lists what still needs text or a
check, and what readers answered to "Did this help?".

- If a guide states a law, a tax or a fee, Drupal asks for a source, a checker who
  is not the writer, and a date before it can be published.
- A guide without text says it is still being written, and search engines are
  asked to skip it. To hide it, change its state to Archived.
- Changing a published guide to Draft keeps the published version online until
  you publish the new one.
- To take a guide down for good, archive it, then add a redirect from its old
  address under Configuration, URL redirects.
- Guides have a feed at `/guides/rss.xml`.

## Accounts

Only administrators make accounts, under People. The new person gets an email
with a link to choose a password. Links work once and last one day. After five
wrong passwords an account is paused for six hours.

Emails are plain text with three marks: a line that starts with `# ` is the
heading, a paragraph such as `Set a new password: https://...` becomes a button,
and everything after `---` is the small print.

This local copy has no mail server, so no email leaves it. On a server, set one
up with `system.mail` in `settings.php`.

## Prices

Fees in a few places are ordinary text, such as service prices. Each service
price lives on its service.

A few choices also change the layout, as in the design:

- Closing, plain color: clay puts the text on the left. Other colors center it.
- Closing, street at night: the street with five shops gets larger type.
- Closing, one row: the sunken gray background gets smaller type.
- Closing, wide drawing: green gets a white button.
- Comparison table: two, three or four columns each have their own type size.

## How it is built

- `web/themes/custom/impeccabyte`: the design. Each section is one component in
  `components/`, with its template, styles and script.
- `web/modules/custom/impeccabyte_site`: shared prices, the header and footer,
  the wording form and the drawings page.
- `config/sync`: all settings, content types and fields.
- `scripts/setup`: makes the content types and sections from `sections.yml`.
- `web/500.html`: the page for when the site breaks. `scripts/setup/error-page.php`
  writes it. Run that again after a change to the styles or the logo.
- `scripts/content`: the first copy of the pages, services, devices and menus.

The templates hold no page copy. The words on the account pages are in
`AccountHooks.php` and `PlainWords.php`, and can be translated like the rest of Drupal.

### Add a kind of section

1. Describe it in `scripts/setup/sections.yml`.
2. Add a component with the same name, with dashes, in the theme.
3. Run the setup script, rebuild caches and export.

```bash
docker compose exec drupal vendor/bin/drush php:script scripts/setup/structure.php
docker compose exec drupal vendor/bin/drush cache:rebuild
docker compose exec drupal vendor/bin/drush config:export
```

The setup script only adds what is missing. It does not change existing fields.

## Save settings

Settings changed in the admin panel live in the database. Export them so they
are kept with the code.

```bash
docker compose exec drupal vendor/bin/drush config:export
```

Pages, services and menu links are content, so they stay in the database. Back
them up with:

```bash
docker compose exec -T drupal vendor/bin/drush sql:dump > backup.sql
```

## Closing the site for a while

Log in, go to Configuration, Development, Maintenance mode, tick the box and
save. Every page then shows the maintenance page with the message from that
form, and people who are logged in as an administrator still see the site. The
heading is in `templates/maintenance-page.html.twig`. Untick the box to open up
again. Keep it short, because search engines drop pages that stay closed.

## Production

On a server the code lives inside the image, and only the database and the
uploaded files are kept in volumes. Build the image from a clean checkout on
another computer, because the server is small:

```bash
git archive HEAD | tar -x -C /path/to/an/empty/folder
docker buildx build --platform linux/amd64 -f docker/production.Dockerfile -t impeccabyte-drupal:production --load /path/to/an/empty/folder
docker save impeccabyte-drupal:production | gzip | ssh SERVER 'gunzip | docker load'
```

The server needs one folder with `docker-compose.production.yml` and a `.env`
that sets `COMPOSE_FILE=docker-compose.production.yml`, `WEB_PORT`, `DB_NAME`,
`DB_USER`, `DB_PASSWORD`, `HASH_SALT`, `SITE_HOSTS`, `BEHIND_PROXY` and
`SITE_URL`. To move to a new image, run these there:

```bash
docker compose exec -T drupal vendor/bin/drush sql:dump > before-update.sql
docker compose up -d
docker compose exec drupal vendor/bin/drush deploy
```

`drush deploy` imports `config/sync`, so settings changed only in the server's
admin panel are lost. Site wording is one of them. Export and commit it first.
The port is open to the server only, so a proxy has to stand in front.

## Set up a new copy

1. Copy `.env.example` to `.env` and fill in the blanks.
2. Run these.

```bash
docker compose up -d --build
docker compose exec drupal composer install
docker compose exec drupal vendor/bin/drush site:install --existing-config --yes
docker compose exec drupal vendor/bin/drush cache:rebuild
docker compose exec drupal vendor/bin/drush php:script scripts/content/content.php
docker compose exec drupal vendor/bin/drush simple-sitemap:generate --uri=http://localhost:8083
docker compose exec drupal vendor/bin/drush search-api:index
docker compose exec drupal vendor/bin/drush cache:rebuild
```

The footer disclosures name partners, so their file,
`scripts/content/disclosures.local.html`, is ignored by Git. Copy it by hand
before the content step.

The Compose project is `impeccabyte-site`. The archived site uses `impeccabyte`,
so do not rename it to that. The volume `impeccabyte-site_db_data` holds the
empty Drupal 12 database from before the move to 11.5.
