# Maintaining Grav Docsify Bridge

How the Bridge works, what it depends on, and what to keep in mind when changing it.

The Bridge moves guides and courses between Docsify and the free Grav Open Publishing Space and Open Course Space
sites, in either direction, with their Markdown kept intact. It's a single web page (`index.html`) and one PHP script
on the web server (`convert.php`) that does the converting:

- **Docsify to Grav:** someone enters the address of a public GitHub or Codeberg repo (or a docsify-this.net link to
  it). The Bridge downloads the repo and sends back a zip: a `pages` folder for Open Publishing Space, or a course's
  folder (or a Courses page and its courses) for Open Course Space.
- **Grav to Docsify:** someone uploads a zip of a Grav site's `user/pages` folder, or of one course's folder. The Bridge
  sends back Docsify pages for a repo shown by Docsify-This, or for a Starter Kit's `docs/` folder.

Each zip has a `bridge-notes.txt` that lists what was moved, anything to check and some tips; a Docsify download starts
it with the steps to publish the site and its Docsify-This link. Preview sample pages shows up to five converted pages
on the page instead of downloading the zip.

Pages the Bridge writes for Docsify can carry hidden notes (HTML comments) with their original Grav settings, so a site
it made goes back to Grav exactly as it was. A site made in Docsify, with no notes, is worked out from its layout.

## What's in this folder

| File or folder | What it is |
|---|---|
| `index.html` | The page: both cards, the preview, its styles in one `<style>` block and its code in one `<script>` |
| `convert.php` | Takes the upload or repo address, works out what it is, runs the conversion and sends back the zip, a preview (JSON) or an error (plain text) |
| `cli-test.php` | Runs the same conversions from the command line, on folders. It does nothing when opened on the web server |
| `src/` | The converter's classes (namespace `OPG`, loaded by Composer's autoloader) – see the next table |
| `tests/round-trip.php` | The checks to run before each commit |
| `tests/samples/` | Small copies of the skeletons, templates, kits and converter output that the checks convert |
| `tests/.htaccess` | Keeps `tests/` off the web (`Require all denied`) |
| `assets/hd-logo.png` | The HibbittsDesign.org logo in the family bar |
| `marked.min.js` | marked 15.0.12, which turns the preview's Markdown into HTML in the browser |
| `vendor/` | Composer's packages, committed so the web server needs no `composer install` |
| `composer.json` and `composer.lock` | The PHP version (8.0 or later) and package (symfony/yaml 6.4) the Bridge needs, and the exact versions installed |
| `.htaccess` | Adds a Permissions-Policy header (no camera, microphone or location) |
| `.user.ini` | Upload and time limits for the web server: 500M uploads, 512M posts and memory, 300 seconds |

### The classes in `src/`

| Class | What it does |
|---|---|
| `Site`, `Page` | The model both directions read into and write from. A `Page` keeps its front matter exactly as written (`yaml`), read (`meta`), its text, images and child pages |
| `GravReader` | Reads Open Publishing Space guides from a `pages` folder |
| `DocsifyWriter` | Writes guides as a Docsify guide site, laid out like the Docsify-This Multiple Guides Site and Guide Site templates |
| `DocsifyReader` | Reads a Docsify guide site back. Pages with hidden notes go back from their notes; otherwise it hands over to `DocsifyFirstReader` |
| `DocsifyFirstReader` | Works out Open Publishing Space guides from a Docsify site the Bridge didn't make: guide folders, numbered sections and pages, and their settings |
| `GravWriter` | Writes guides as a `pages` folder; its `writePage()` writes any page, courses included |
| `CourseGravReader` | Reads one Open Course Space course from its own folder |
| `CourseDocsifyWriter` | Writes a course laid out like the Docsify Open Course Starter Kit, and a Courses page for several courses |
| `CourseDocsifyReader` | Reads a Docsify course back: from its notes, or worked out from a course made in Docsify |
| `CourseGravWriter` | Writes a course as an Open Course Space course folder |
| `CourseSite` | A whole site of several courses, in either direction: its Courses page and a folder per course |
| `Callouts` | Callout shortcodes (`[reflection]`) and Docsify callouts (`> [!TIP]`), plus `[details]`, `[excerpt]`, `[topics]` and other shortcodes that wrap text |
| `Embeds` | Embed shortcodes (slides, video, H5P, buttons, icons, badges …) and the HTML Docsify shows for them |
| `Links` | Links between pages, links that only work on the Grav site, new-tab links and image options |
| `Glossary` | Glossary terms and the Glossary page's list |
| `Helpers` | Small shared pieces: folder names, hidden notes, cards, code kept apart while converting, the Docsify site's colour and Continue reading setting |
| `Preview` | Picks the sample pages for Preview sample pages |

## Trying it

MAMP serves the folder at http://localhost:8888/grav-docsify-bridge/. Both cards work there, as on the live site;
the Docsify to Grav card also needs an internet connection, to download the repo.

From the command line, `cli-test.php` runs one conversion from a folder into another:

```bash
php cli-test.php grav2docsify tests/samples/grav-guides /tmp/bridge-out
```

Its directions are `grav2docsify`, `docsify2grav`, `course2docsify`, `course2grav`, `courses2docsify` and
`courses2grav`. After the two folders it takes `single` (a single guide site), `clean` (Docsify pages without the
hidden notes, as on the live site unless Keep notes is ticked) and `site=https://…` (the original site's address).
It prints the notes instead of writing `bridge-notes.txt`. The comment at the top of `cli-test.php` lists the forms.

## Checking it

Before each commit:

1. Run the round trips from the Bridge's folder:

   ```bash
   php tests/round-trip.php
   ```

   Every line should say "passed", ending with "All checks passed." (38 checks at the time of writing). It converts each
   sample in `tests/samples/` to the other side and back with `cli-test.php`, then checks that Grav samples come back
   file for file, that Docsify samples come back with the same text, and a list of single cases that once came back
   changed (glossaries, image sizes, a Preface, the site's colour, Continue reading, the course menu's name …). The
   comment at the top of the script says where each sample comes from.

2. Check the PHP files for syntax errors:

   ```bash
   for f in convert.php cli-test.php src/*.php tests/round-trip.php; do php -l "$f"; done
   ```

3. To see Grav output in a real site, put it in one of the two Grav test sites and open them in MAMP (Grav 2, with
   the Quark 2 Open Publishing theme and My Theme, which extends it):

   - `~/GitHub/_TESTS/bridge-grav-guide` – http://localhost:8888/_TESTS/bridge-grav-guide/
   - `~/GitHub/_TESTS/bridge-grav-course` – http://localhost:8888/_TESTS/bridge-grav-course/

   Their pages should load with no PHP warnings, and each site's `logs` folder should hold only `popularity`. Anything
   else there (such as `grav.log`) is worth reading. `~/GitHub/_TESTS/update-all-sites.md` explains how to update
   Grav, plugins and themes in these sites.

When a skeleton, template, kit or one of the other converters changes on purpose, copy its new files over the old
sample in `tests/samples/` and run the checks again.

## What it depends on outside this folder

| What | Where | Used for |
|---|---|---|
| PHP 8.0 or later | The web server | With the zip extension (ZipArchive), curl for repo addresses, and fileinfo (optional) to check that an upload is a zip |
| symfony/yaml 6.4 | `vendor/`, from Composer | Reading and writing Grav front matter (6.4.49 at the time of writing). After changing `composer.json`, run `composer update` and commit `vendor/` and `composer.lock` |
| GitHub and Codeberg | `github.com/…/archive/….zip` and `codeberg.org/…/archive/….zip` | Downloading a repo for Docsify to Grav, over HTTPS only. The address is built in `convert.php` from the owner, repo and branch, never taken as sent |
| Tailwind CSS 3.4.17 | cdn.tailwindcss.com, pinned to that version | The page's layout and colours |
| `shared.css` | hibbittsdesign.org, from the hibbittsdesign-org repository | Design tokens and fonts, shared with hibbittsdesign.org |
| `tools.css` | tools.hibbittsdesign.org, from the grav-converters repository | The look shared by the Docsify and Grav Site Tools (family bar, chips, cards) |
| Google Analytics | googletagmanager.com, property G-5BW4N72FHR (as hibbittsdesign.org) | Counting visits, only on grav-docsify-bridge.hibbittsdesign.org |

`shared.css` and `tools.css` each have one copy, in their own repository. `index.html` links them with `?v=1`; after
changing either one, bump that number on every page that links it.

The pages the Bridge writes link to a few more places, which readers' browsers load, not the Bridge: docsify-this.net
(the Docsify-This link in `bridge-notes.txt`), api.iconify.design (icons in a course's sidebar links), Embedly cards
and H5P's resizer script.

## What it relies on in Docsify and Grav

The Bridge reads and writes the layouts of the Docsify-This templates, the Docsify Starter Kits, Docsify Site Starter,
the Open Publishing Space and Open Course Space skeletons, and the Quark 2 Open Publishing theme they use. Nothing
fetches these at run time: if one of them changes a file name, front matter field or class below, the Bridge carries
on without an error, but guides or courses lose that part. Find the name in `src/`, change it there and in the
matching sample, and run the checks.

### On the Docsify side

| In Docsify | Where | What the Bridge does with it |
|---|---|---|
| `home.md` | Any folder of the repo; the shortest path wins (top, repo folder or a kit's `docs/`) | That folder is the Docsify site (`findDocsifyFolder()` in `convert.php`) |
| `_sidebar.md` in a folder | Guide sites | A folder with its own sidebar with links is a guide (with none, a sidebar at the top makes a single guide site). `- [Title](file.md)` is a section; `- Title` starts a group whose first link (Overview) is the section's page and whose other links are its pages |
| `_navbar.md` | Guide sites and courses | Links to the guide's or course's own pages that aren't in the sidebar become menu pages (Topics, Resources …), in the navbar's order. `- [Name](home.md ":class=site-title")` is read as the site's or course's name |
| `README.md` in a folder | Guide sites | A guide's home, or a section's page |
| `<div class="card">` blocks in `card-list`, `card-list-rows`, `card-list-sections` or `card-list-guides` | Guides page and guide homes | Each guide's and section's card (image, label, title, description). The list's class gives Cards Per Row (`card-list-rows` 1, `card-list` 2, otherwise 3); `card-lines-2` or `card-lines-3` gives the Description Line Limit |
| `<div class="guide-cover">` (and `guide-cover-portrait`) | Guide homes | A small cover: image, title, subtitle, authors, edition, licence (`:class=navpill`) and Start Reading |
| `--theme-color` in `assets/css/custom.css` (the last one, outside comments and the dark mode colours in `:root:not(.light-embed)`) | Starter Kits | Becomes the Guide Color or Course Color (`navbar_bg_color`) |
| `link-color=` (or `theme-color=`, in older links) in the first docsify-this.net link in `README.md` | Docsify-This repos, as Docsify Site Starter writes them | The same, when there's no `custom.css` |
| `docsify-keep-my-place.js` in `index.html`, outside comments | Starter Kits | A guide's Continue reading link (`keep_my_place`) on; off otherwise |
| `keep-my-place=true` in the README's Docsify-This link | Docsify-This repos | The same, when there's no `index.html`; on when there's neither file |
| `name: '…'` in `index.html` | Starter Kits | The site's or course's name; for a course with no name it's "My Course" |
| `module-01.md`, `week-1` … in the sidebar (two or more), or one `session-01.md` | Courses | Marks a Docsify course; the word before the numbers in their links ("Week 1 (Jan 4 – 10)") names the course menu's page of modules: Weeks, Units, Sessions, or Modules |
| `:class=banner-image` or `banner-tall-image` on an image | Kit courses | A banner at the top of the home page becomes the course's header image; on a module page, the module's. Grav crops it with `?cropZoom=1200,300` (or `1200,420`), and the crop comes back as a banner |
| `<blockquote class="announcement">` (also `announcement announcement-card`) | Course homes | Each becomes a part of the home page in an alert box, shown with `[plugin:page-inject]` |
| `lms-schedule.md` beside `schedule.md` (any `lms-` copy) | Open Course Starter Kit | Left out: Grav embeds the page itself |
| An `<iframe>`, maybe inside `<div class="video-container-16by9">` | Kits and Docsify-This | Becomes `[googleslides]`, `[youtube]`, `[h5p]` or `[iframe]`; the Bridge writes embeds back inside that div |
| `:class=button` (and `button-rounded`), `<span class='badge'>`, `:fas fa-calendar:` icons, `<div class="accordion">` | Kits and Docsify-This | Become `[button]`, `[badge]`, `[fa]` and `[details … class="accordion"]` |
| `<!-- {docsify-ignore} -->` | Headings and card titles the Bridge writes | Keeps them out of the sidebar; removed on the way to Grav |
| `<style>aside.sidebar, button.sidebar-toggle { display: none … }</style>` | End of pages outside the reading order | Hides the sidebar (`DocsifyWriter::HIDE_SIDEBAR`); removed on the way back |
| `<style>aside.nav { display: none … }</style>` and the comment above it | End of a Site Starter course's or workshop's `home.md`, with the Page Table of Contents on | Hides the Table of Contents on that page; removed on the way to Grav (`Helpers::withoutHidePageToC`) |
| A folder named with a language code (`fr`, `pt-br` …) with its own `home.md` | Docsify-This multilanguage sites | A translation: noted and left out |

### On the Grav side

| In Grav | What the Bridge does with it |
|---|---|
| Numbered folders (`01.what-is-open-education`) | Grav's order. Unnumbered folders in a guide are menu pages; numbered ones are sections and pages |
| `reader-list.md` or `guide-list.md` | The Guides page. Written as `00.guides/reader-list.md` for a site made in Docsify |
| `section-list.md` or `guide.md` | A guide's home. Written as `section-list.md`; `section.md` for a section, `section-page.md` for a page, `default.md` for a menu page |
| `course.md` | A course's own folder (its settings). More than one in a zip means a whole Open Course Space site |
| `course-list.md` | The Courses page |
| `module.md` and its numbered folders (`course-page.md`) | The Modules page and its modules; numbered `course-page.md` folders inside a module are its pages (as the Common Cartridge Converter writes them) |
| `blog.md` with `item.md` folders | A course of Weekly Units, used as the modules (the first numbered `blog.md` when there's no `module.md`) |
| `30.modules/course-page.md` | A plain Modules page, as the Common Cartridge Converter writes a course of one module |
| `01.home/` with `_part` folders (`alert.md`, `item.md`) and `[plugin:page-inject](../home/_part)` | The course home and the parts it shows; other folders inside it are the home page's own pages (shown as cards) |
| `headerimage/`, `sidebar/`, `footer/` (`default.md`) | The course's banner, its sidebar (Contact details and link groups) and footer |
| A `readme` folder in a course | The skeleton's Read Me (about the Grav site): noted and left out |
| `published: false` | A guide or course that's switched off: noted and left out |
| Guide settings: `title`, `subtitle`, `cover_image`, `cover_image_alt`, `cover_image_layout`, `badge_label`, `authors`, `edition`, `last_updated`, `section_label`, `show_section_label`, `cards_per_row`, `card_description_lines`, `license`, `license_url`, `attribution_text`, `show_oer_attribution`, `side_box`, `keep_my_place`, `navbar_bg_color`, `hide_from_menu`, `menu`, `menu_order`, `glossary` | Read for the Docsify pages; written with the skeleton's defaults for a site made in Docsify (see `guideSettings()` in `DocsifyFirstReader`) |
| Section and page settings: `section_number`, `numbered`, `learning_objectives`, `side_box`, `redirect`, `image`, `description` | The label above a title ("Chapter 2"), the Learning Objectives box, the Side Box, a section that redirects to a page, card images and text |
| Course and module settings: `title`, `description`, `header_image`, `header_image_file`, `header_image_alt_text`, `header_image_credit`, `header_image_creditlink`, `course_home`, `page-inject`, `visible`, `routable` | The course's name and description, each module's banner and credit, which pages are shown |
| `markdown: extra: true` | Turned on for a page made in Docsify that has footnotes (Grav shows them only with Markdown Extra) |
| The callout shortcodes in the theme's `CourseContentShortcode.php` | Listed in `Callouts::SHORTCODES` (see below) |

## How things behave

### Working out what was sent

`convert.php` decides from what's in the zip or repo:

- **A repo address** is always Docsify to Grav. In the Docsify site's folder: a Courses page this Bridge made, or a
  `home.md` with cards linking to course folders (`folder/home.md`, each with a `home.md` and `_sidebar.md`), is a site
  of several courses (`CourseSite::toGrav`). Otherwise `modules.md`, two or more module or week links in `_sidebar.md`,
  or a page with a course note is one course. Courses in folders that don't match get an error that the Bridge works
  with one course or with guides. Anything else is read as guides.
- **An uploaded zip** is always Grav to Docsify. A `course.md` means a course (more than one: a whole Open Course Space
  site); otherwise a `section-list.md` or `guide.md` means guides. A zip of a Docsify site, or a repo of Grav pages, gets
  an error that says which card to use.

Only `.md` files, images (jpg, jpeg, png, webp, gif, svg) and `index.html` are unzipped. Uploads and repos are capped at
200 MB, 20,000 files and 500 MB unzipped. Each conversion runs in its own temporary folder (`opg-…`, readable only by
the web server), which is removed when the request ends, however it ends.

### Docsify to Grav: guides

- **A site this Bridge made** goes back from its hidden notes: each page's note gives its Grav file, front matter and
  images. A title or subtitle changed in Docsify goes into the settings; the rest of the front matter comes back as
  written. The text the Bridge added (titles, cards, back links) is between `<!-- grav:gen -->` marks and is left out.
- **A site made in Docsify** is worked out from its sidebars, navbars and cards (`DocsifyFirstReader`). Settings that
  only Grav has get the skeleton's defaults, and `bridge-notes.txt` lists them. Pages not in a guide (such as an About
  page) aren't moved and are listed; the top `README.md` is the repo's own GitHub page, not part of the site.
- A list on a guide home that only links to the guide's own pages (the Open Publishing Starter Kit's "Website Pages")
  is left out: Grav shows section cards. A site's own `_coverpage.md` and `_footer.md` aren't used in Grav, and are
  listed.
- A card without a number among numbered ones, such as Docsify Site Starter's Preface, becomes an unnumbered section.
- A Glossary on its own in the sidebar becomes the guide's Glossary menu page, its list goes into the `glossary:`
  settings, and links to its entries become `[term]…[/term]`.
- Docsify-This's image grid (a list of three or more images and nothing else) becomes one image a line.
- Pages whose text talks about Docsify (`_sidebar.md`, "published with Docsify") are listed to check their wording,
  for guides and courses alike. A page with footnotes gets `markdown: extra: true`, so Grav shows them.
- The tips say how to set the site's Home Page and Site Title, which Grav keeps outside the `pages` folder.

### Docsify to Grav: courses

- **A course this Bridge made** goes back from its notes: the home page's note keeps the course's folder, settings,
  header image and a footer that only credits Grav. A module's title edited in the sidebar or its heading renames it.
- **A course made in Docsify** becomes a new course folder, named after the course (from the Courses page's card, the
  navbar's site title, `name:` in `index.html` or the README's `#` title, in that order; otherwise "My Course",
  `01.my-course`). Each sidebar link to a page of the site is a module; module pages not in the sidebar become hidden
  modules. A course whose sidebar lists only weeks gets a Weekly Units page, and weeks not listed yet are unpublished.
- Each navbar link becomes a menu page, and the Contact page and the sidebar's link groups become the course sidebar
  (a link to the Contact page goes to the course's home page, which shows it).
- A module's banner and its `<small>Photo: …</small>` credit become its header image, and a Learning Objectives TIP its
  learning objectives. Its description is its `## … <!-- {docsify-ignore} -->` heading, or else its card's text on the
  Modules page, or else its first paragraph. Its headings move down a level (`##` to `###`), unless they already
  start at `###`.
- A course with no banner on its home page gets its first module's banner as its header image.
- **A site of several courses** becomes a Courses page (`course-list.md`) and a folder for each course – for a site
  made in Docsify, in the order of the cards on its home page, with each course's name and description from its card.

### Grav to Docsify: guides

- Each guide becomes a folder: `README.md` (its home), a folder per section with its `README.md` and pages, images
  beside their pages, a `_sidebar.md` with the reading order (which also sets Previous/Next) and a `_navbar.md`.
- The Guides page becomes `home.md` with a card for each guide. One guide and no Guides page (as in a Pressbooks book)
  makes a single guide site: the guide's home is `home.md` and its sections are top-level folders. Ticking Single
  guide site makes one from the first guide.
- A section with no text of its own that redirects to one of its pages (as the Pressbooks Converter's parts do) leads
  to that page from its card, Start Reading and the sidebar, since a Docsify page can't redirect.
- Learning Objectives become a TIP at the top of the page. As a page has one TIP in Grav, the text's own TIPs become
  NOTEs in Docsify, with a note so they come back as TIPs.
- A section's or page's Side Box becomes a NOTE at the end of the page; a guide's Side Box a TIP.
- Menu pages hide the sidebar, link back to the guide home and are linked from the navbar in `menu_order`.
- Glossary terms in the glossary become links to the Glossary page's entry, with the definition as the link's title.
- Links to pages that aren't moved (the blog, an About page) become full links to the Grav site when its address is
  given, and are listed in `bridge-notes.txt` otherwise.

### Grav to Docsify: courses

- A course becomes a Docsify course like the Open Course Starter Kit: `home.md` (the header image, the course's name,
  its text with each page-inject part in its place, reminders in the Starter Kits' announcement box), a page per module
  (`module-01.md`, named from the module's folder), pages inside a module (`module-02-01-….md`), the home page's own
  pages (`home-….md`), menu pages, `contact.md`, `images/`, `_sidebar.md`, `_navbar.md` and any `_footer.md`.
- The Modules page gets a page of its own (`modules.md`) only when its modules have a description or image to show;
  otherwise links to it go to the course home.
- A course sidebar's sections of links become groups in `_sidebar.md`; the rest goes on the Contact page.
- A week's summary (above `===`) shows only in Grav's Weekly Units list, so it's kept in a hidden note.
- A whole Open Course Space site becomes a `home.md` Courses page with a card for each published course, and a folder
  per course. A course with no Modules or Weekly Units page, or switched off, is noted and left out.
- The tips mention the This Week section, which Docsify doesn't update by date.

### Hidden notes

- A page's note is its first lines: `<!-- grav: {"file":"…","images":[…]}` then its front matter, then `-->`. Docsify
  ends a comment early at a blank line or one that could start a block (a heading, list, quote …), so such front matter
  lines are written as `.` and kept in the JSON's `lines`. Any `-->` is written as `--&gt;` or `-->`.
- Other notes: `<!-- grav:gen -->` around added text, `<!-- grav-embed: … -->` above an embed's HTML, `<!-- grav:=== -->`
  where Grav's `===` was, `<!-- grav:modules-page -->`, `<!-- grav:/part -->` and `<!-- grav:sidebar-group … -->`.
- Without Keep notes for moving back to Grav (and with `clean` in `cli-test.php`), `Helpers::removeGravNotes()` takes
  every note out after converting. The pages can still move back, worked out from their layout.
- A note's Grav file is only used when it's a plain path inside the pages folder (`Helpers::isSafeGravFile()`), and an
  image only when it's inside the site (`Helpers::imageInside()`).

### Callouts, embeds and links (both directions)

- The callout shortcodes and their Docsify callouts are in `Callouts::SHORTCODES`: `objectives`, `reflection` and
  `exercise` are TIPs; `key-takeaways`, `definition` and `process-note` NOTEs; `example`, `feedback-requested` and
  `announcement` IMPORTANT; `project-brief` WARNING; `case-study` CAUTION. `index.html` has the same list for the
  preview: keep the two in step. A callout with no note becomes the shortcode whose type and heading match it, or
  stays a callout, which the theme also shows.
- Code blocks and `code` are set aside while converting (`Helpers::hideCode()`), so shortcodes and links inside code
  stay as written.
- An image's size (`:size=50%`, `:size=300x200`) becomes a style in Grav (`?style=width:50%`) and its size again on the
  way back. Grav has no `:no-zoom`, so it's dropped.
- A link that opens in a new tab is `?target=_blank` in Grav and `':target=_blank'` in Docsify.
- In Docsify, a link from a page in a folder starts with `/`, so it also works when browsing the files on GitHub.
- Shortcodes Docsify can't show are listed in `bridge-notes.txt`.

## Conventions

### Code

- Keep code readable for junior and intermediate developers: plain steps, clear names, brief comments – plain
  if/else steps, no `??`, arrow functions or template literals in JavaScript.
- Classes and functions start with a comment saying what they do, often with an example; keep them up to date.
- A page's own styles stay in its `<style>` block.
- Add a check to `tests/round-trip.php` for each case that once came back changed, and a sample when a new kind of
  site is supported.

### Words

- Use en dashes (–), never em dashes, in anything people read. Say "web server", never a bare "server".
- Word things positively: say what people get, not what they're spared.
- List Docsify before Grav.
- Messages from `convert.php` are shown on the page as they are, so they follow these rules too.

### The look

The Bridge belongs to the [Docsify and Grav Site Tools](https://tools.hibbittsdesign.org/) family, with the converters
and Docsify Site Starter: the same family bar at the top of the header, type (Public Sans, JetBrains Mono) and card
styles from `tools.css`. Docsify things are green, Grav things purple, the Bridge blue.

- The Bridge spans both families, so its accent is the steel blue of hibbittsdesign.org (#3d6f9e). The `tailwind.config`
  in `index.html` remaps Tailwind's `sky` and `stone` colours to that palette.
- The favicon and the icon beside the title are the two-way arrows from the Bridge's card on the tools page, white on
  that blue.
- The Docsify and Grav chips on each card use `--docsify` and `--helios` from the shared styles; the Docsify chip's
  text is a shade darker in light mode (#2d7340) for WCAG AA contrast.
