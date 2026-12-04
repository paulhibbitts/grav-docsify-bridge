# Grav Docsify Bridge

Moves sites between Grav and Docsify, both ways, so the same Markdown pages can be published with Docsify-This (or a
Docsify Starter Kit) and with Grav:

- Grav Open Publishing Space guides ⇄ a Docsify guide site (one guide, or several on a Guides page)
- a Grav Open Course Space course, or a site of several courses ⇄ a Docsify course site

It runs on PHP with no build step: `index.html` is the web form and `convert.php` does the work (a zip in, a zip
out, or a preview). Pages moved to Docsify carry hidden notes (HTML comments) with what's needed to come back to Grav
unchanged; the `clean` option leaves them out.

`src/`:

- `Site.php`, `Page.php` – the model both directions read into and write from
- `GravReader.php` / `GravWriter.php` – Open Publishing Space guides (the `user/pages` folder)
- `DocsifyReader.php` / `DocsifyWriter.php` – Docsify guide sites; `DocsifyFirstReader.php` reads one made in Docsify
- `CourseGravReader.php` / `CourseGravWriter.php` and `CourseDocsifyReader.php` / `CourseDocsifyWriter.php` –
  courses; `CourseSite.php` – a site of several courses
- `Links.php`, `Glossary.php`, `Callouts.php`, `Embeds.php` – links between pages, glossary terms, callouts and
  shortcodes (icons, badges, videos …), each in its Grav and Docsify forms
- `Preview.php` – the web form's preview; `Helpers.php` – small shared helpers

## Tests

Run before every commit:

```bash
php tests/round-trip.php
```

Each check moves a sample from `tests/samples/` to the other format and back, and checks the result is the same
(the top of `tests/round-trip.php` lists the samples). Two samples are real converter output, copied from the other
converters' `tests/expected/` folders: a Pressbooks book (`pressbooks-book`) and a Common Cartridge course
(`common-cartridge-course`). When a converter's output changes on purpose, copy its sample again, putting the
address name back where the converter's tests use BOOK-SLUG or COURSE-SLUG. Two more (`jumpstart-guide`,
`jumpstart-course`) are a guide and a course as Docsify Site Creator makes them. To test a new case, add
a check to `tests/round-trip.php`.

## Running it

One move from the command line (options at the top of `cli-test.php`):

```bash
php cli-test.php grav2docsify <Grav pages folder> <output folder> [single] [clean] [site=https://original-site]
php cli-test.php docsify2grav <Docsify site folder> <output pages folder>
php cli-test.php course2docsify <course folder> <output folder>
php cli-test.php course2grav <Docsify course folder> <output pages folder>
```

`single` makes a site of one guide (its home page is home.md); `site=` turns links that only work in Grav into full
links to the original site.

For a bigger run on a real site, clone one next to this repo:

- `share-move-reuse` – the Share, Move, Reuse guides as Grav pages for each platform (`quark2/pages`, `quark/pages`,
  `hor/pages` …), e.g. `php cli-test.php grav2docsify ../share-move-reuse/quark2/pages /tmp/smr`
- `docsify-this-share-move-reuse-site` – their Docsify-This version, made with the bridge and edited since, so
  compare by eye rather than expecting the same files
- `docsify-open-publishing-pressbooks-books-site` – six converted Pressbooks books on Docsify-This

## Live use

The bridge runs at grav-docsify-bridge.hibbittsdesign.org. The Grav Pressbooks Converter and the Grav Common
Cartridge Converter send their zips to it for their Docsify-This and Starter Kit downloads, so a change here also
changes their Docsify output once deployed. Its upload limits are in its own `.user.ini`.

## Working with Paul

- Paul makes all commits and pushes, and deploys. Suggest a commit message as one plain sentence, with no colon.
- Keep code readable for junior and intermediate developers: plain steps, clear names, brief comments on why
  – plain if/else steps, no `??`, arrow functions or template literals.
- `assets/shared.css` (also used on hibbittsdesign.org) is a copy kept the same by hand: after changing it, copy it to
  the other repos. The shared tools look, `tools.css`, has one copy, in the grav-converters repo (the tools page);
  this page links it from tools.hibbittsdesign.org with a `?v=` number, bumped on every page after changing it. A page's own styles stay
  in its `<style>` block.
- Use en dashes (–), never em dashes, in anything people read.
- Say "web server", never a bare "server".
- Converted pages should look like Docsify-This and its Starter Kits as they are – no extra styling that makes them
  look unlike other Docsify sites.
