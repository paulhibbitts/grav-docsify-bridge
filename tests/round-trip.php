<?php
// Round-trip tests: converts each sample in tests/samples to the other format and back, then checks the result.
// Run from the converter's folder, before committing a change:  php tests/round-trip.php
// Every check should say "passed"; anything else lists what differs.
//
// The samples are small copies of public starter content (smaller images – the converter only copies them):
//   grav-guides    – the Grav Open Publishing Space skeleton's two guides (also tested renamed to guide.md and guide-list.md)
//   grav-extras    – a tiny guide with cases that once came back changed (Markdown-version links, banners, classes …)
//   01.cpt363-basic – a course in its own folder: the Grav Open Course Space skeleton's CPT363-1
//   03.cpt363-advanced – CPT363-3, organised by weekly units (only the pages that are converted)
//   docsify-guide  – the Docsify-This Guide Site template
//   docsify-course – the Docsify Open Course Starter Kit (its docs folder, without assets)
//   docsify-courses-site – the Docsify-This Courses Site Template: a Courses page and three course folders
//   pressbooks-book – Working Group Guide (excerpt) as the Grav Pressbooks Converter makes it, on a Books page
//   common-cartridge-course – Digital Animation as the Grav Common Cartridge Converter makes it for Open Course Space
//   jumpstart-guide, jumpstart-course, jumpstart-project, jumpstart-workshop, jumpstart-workshop-one-session – a guide, a
//   course, project documentation and two workshops as Docsify Site Starter makes them (its example pages, for Docsify-This; images left out)
//   (both copied from the converters' tests/expected output, with the address name put back for BOOK-SLUG or
//   COURSE-SLUG; copy them again when the converters' output changes on purpose)
// (a whole Open Course Space site of two courses is put together from these in test 5)
// To update a sample after a skeleton, template or kit changes on purpose, copy its new files over the old ones.

if (PHP_SAPI !== 'cli') {
    exit; // command line only – nothing runs if this file is ever opened in a browser
}

require_once dirname(__DIR__) . '/vendor/autoload.php';

use OPG\Callouts;
use OPG\CourseDocsifyReader;

$samples = __DIR__ . '/samples';
$work = sys_get_temp_dir() . '/converter-round-trip-' . getmypid();
mkdir($work);

$failed = 0;

// 1. Grav guides → Docsify → Grav: the same files as the original. The Sample Guide is switched off in the skeleton
//    (and so isn't converted), so it's switched on in a copy here
copyFolder("$samples/grav-guides", "$work/guides");
switchOn("$work/guides/02.sample-guide/section-list.md");
convert('grav2docsify', "$work/guides", "$work/guides-docsify");
convert('docsify2grav', "$work/guides-docsify", "$work/guides-back");
$failed += report('Grav guides come back identical', sameFiles("$work/guides", "$work/guides-back"));

// 1a. A switched-off guide isn't converted (as on the Grav site's Guides page)
convert('grav2docsify', "$samples/grav-guides", "$work/guides-off-docsify");
$differences = [];
if (is_dir("$work/guides-off-docsify/sample-guide") || !is_dir("$work/guides-off-docsify/open-education-essentials")) {
    $differences[] = 'the switched-off Sample Guide was converted, or the other guide wasn\'t';
}
$failed += report('A switched-off guide is left out', $differences);

// 1a2. In a site of several guides, each guide's sidebar starts with its name, linked to its home, and its reading
//      pages have no back link
$differences = [];
$sidebar = (string)file_get_contents("$work/guides-docsify/open-education-essentials/_sidebar.md");
if (!preg_match('/^\[\*\*[^*]+\*\*\]\(open-education-essentials\/README\.md\)\n/', $sidebar)) {
    $differences[] = 'the sidebar doesn\'t start with the guide\'s name linked to its home';
}
foreach (filesIn("$work/guides-docsify/open-education-essentials") as $file) {
    $text = (string)file_get_contents("$work/guides-docsify/open-education-essentials/$file");
    if (str_ends_with($file, '.md') && str_contains($file, '/') && preg_match('/^\[← /m', $text) === 1) {
        $differences[] = "$file has a back link";
    }
}
$failed += report('A guide\'s name in its sidebar links home, and its reading pages have no back link', $differences);

// 1a3. With the original site's address, links between converted pages stay Docsify links (only links that work
//      in Grav alone become full links to the site)
convert('grav2docsify', "$samples/grav-extras", "$work/guides-site", 'single site=https://example.org');
$differences = [];
foreach (filesIn("$work/guides-site") as $file) {
    if (!str_ends_with($file, '.md')) {
        continue;
    }
    preg_match_all('/\]\(https:\/\/example\.org\/([^)\s?#]+)/', (string)file_get_contents("$work/guides-site/$file"), $found);
    foreach ($found[1] as $path) {
        if (is_file("$work/guides-site/$path")) {
            $differences[] = "$file links to the converted page $path on the Grav site";
        }
    }
}
$failed += report('Links between converted pages stay Docsify links when the site\'s address is given', $differences);

// 1a4. A Glossary that's a section of its own (as the Pressbooks Converter makes it) instead of a menu page: terms
//      link to its entries, and come back to Grav as [term]
copyFolder("$samples/grav-extras", "$work/section-glossary");
$guideFolder = "$work/section-glossary/01.test-guide";
mkdir("$guideFolder/02.glossary");
$glossaryText = str_replace("menu_order: 1\n", '', (string)file_get_contents("$guideFolder/glossary/default.md"));
file_put_contents("$guideFolder/02.glossary/section.md", $glossaryText);
unlink("$guideFolder/glossary/default.md");
rmdir("$guideFolder/glossary");
convert('grav2docsify', "$work/section-glossary", "$work/section-glossary-docsify", 'single');
convert('docsify2grav', "$work/section-glossary-docsify", "$work/section-glossary-back");
$differences = [];
$page = (string)file_get_contents("$work/section-glossary-docsify/links-and-images/README.md");
if (!str_contains($page, '[Markdown](/glossary/README.md?id=glossary-markdown "')) {
    $differences[] = 'the Markdown term doesn\'t link to its entry in the Glossary section';
}
$pageBack = (string)file_get_contents("$work/section-glossary-back/01.test-guide/01.links-and-images/section.md");
if (!str_contains($pageBack, '[term]Markdown[/term]') || !str_contains($pageBack, '[term name="OER"]open resources[/term]')) {
    $differences[] = 'the terms didn\'t come back to Grav as [term]';
}
$failed += report('A Glossary section\'s terms link to their entries, and come back to Grav', $differences);

// 1a5. The same guide moved without hidden notes (clean) and back: its Glossary section stays a section
convert('grav2docsify', "$work/section-glossary", "$work/section-glossary-clean", 'single clean');
convert('docsify2grav', "$work/section-glossary-clean", "$work/section-glossary-clean-back");
$differences = [];
if (!is_file("$work/section-glossary-clean-back/01.test-guide/02.glossary/section.md")) {
    $differences[] = 'the Glossary section didn\'t come back as a section';
}
$failed += report('A clean Glossary section comes back to Grav as a section', $differences);

// 1b. A tiny guide with cases that once came back changed: the same files as the original
convert('grav2docsify', "$samples/grav-extras", "$work/extras-docsify", 'single');
convert('docsify2grav', "$work/extras-docsify", "$work/extras-back");
$failed += report('Grav test guide comes back identical', sameFiles("$samples/grav-extras", "$work/extras-back"));

// 1b2. In the Docsify version, a page in a folder links to other pages with a / (so the link also works on GitHub),
//      keeps its link to a page's Markdown version as it is, and lists that link in its hidden note
$page = (string)file_get_contents("$work/extras-docsify/links-and-images/README.md");
$differences = [];
if (!str_contains($page, "[the guide's home](/home.md)")) {
    $differences[] = 'the link to the guide home doesn\'t start with /';
}
if (!str_contains($page, '[as Markdown](/test-guide/links-and-images.md')) {
    $differences[] = 'the link to the page\'s Markdown version was changed';
}
if (!str_contains($page, '"kept":["/test-guide/links-and-images.md"]')) {
    $differences[] = 'the hidden note doesn\'t list the kept link';
}
// a page at the site's top keeps its links without a /
$guidesPage = (string)file_get_contents("$work/guides-docsify/home.md");
if (!str_contains($guidesPage, '](open-education-essentials/README.md)')) {
    $differences[] = 'a link on the Guides page starts with /';
}
$failed += report('Links from pages in folders start with /, and kept links stay as they are', $differences);

// 1b3. Glossary terms in the Docsify version: a link to the Glossary page with the definition as its title (Markdown
//      marks gone, code kept, " as &quot;); a term in other words keeps its name; a term not in the glossary stays text
$differences = [];
$markdownTerm = '[Markdown](/glossary.md?id=glossary-markdown "A simple text format for web pages – **bold**, ## Heading – with &quot;plain&quot; text you control.")';
if (!str_contains($page, $markdownTerm)) {
    $differences[] = 'the Markdown term isn\'t a glossary link with its definition';
}
if (!str_contains($page, '<!-- grav: [term name="OER"] -->[open resources](/glossary.md?id=glossary-oer "Open Educational Resources: free to use and openly licensed.")')) {
    $differences[] = 'the term in other words isn\'t a glossary link that keeps its name';
}
if (!str_contains($page, '<!-- grav: [term] -->a term not in the glossary<!-- grav: [/term] -->')) {
    $differences[] = 'the term not in the glossary was changed';
}
// each glossary entry has its anchor, which the terms' links open at
$glossaryPage = (string)file_get_contents("$work/extras-docsify/glossary.md");
if (!str_contains($glossaryPage, '<a id="glossary-markdown"></a>**Markdown**<br>')) {
    $differences[] = 'a glossary entry has no anchor';
}
$failed += report('Glossary terms link to the Glossary page, with their definitions', $differences);

// 1b4. The same guide moved without hidden notes (clean) and back: the Glossary page's list goes back into its
//      settings, its terms become [term] again, and a term in other words gets its name back from its definition
convert('grav2docsify', "$samples/grav-extras", "$work/extras-clean", 'single clean');
convert('docsify2grav', "$work/extras-clean", "$work/extras-clean-back");
$differences = [];
$glossaryFiles = glob("$work/extras-clean-back/*/glossary/default.md");
$glossaryPage = (string)file_get_contents(firstOr($glossaryFiles, '/dev/null'));
if (!str_contains($glossaryPage, "glossary:\n") || !str_contains($glossaryPage, 'term: OER')) {
    $differences[] = 'the Glossary page has no glossary: settings';
}
if (!str_contains($glossaryPage, "\n[glossary]")) {
    $differences[] = 'the Glossary page has no [glossary]';
}
$pageFiles = glob("$work/extras-clean-back/*/*links-and-images/section.md");
$sectionPage = (string)file_get_contents(firstOr($pageFiles, '/dev/null'));
foreach (['[term]Markdown[/term]', '[term name="OER"]open resources[/term]'] as $term) {
    if (!str_contains($sectionPage, $term)) {
        $differences[] = $term . ' didn\'t come back';
    }
}
$failed += report('A clean Glossary page and its terms come back to Grav', $differences);

// 1c. The same guides with the newer page names (guide.md for each guide, guide-list.md for the Guides page):
//     they come back with those names
copyFolder("$work/guides", "$work/renamed");
rename("$work/renamed/00.guides/reader-list.md", "$work/renamed/00.guides/guide-list.md");
rename("$work/renamed/01.open-education-essentials/section-list.md", "$work/renamed/01.open-education-essentials/guide.md");
rename("$work/renamed/02.sample-guide/section-list.md", "$work/renamed/02.sample-guide/guide.md");
convert('grav2docsify', "$work/renamed", "$work/renamed-docsify");
convert('docsify2grav', "$work/renamed-docsify", "$work/renamed-back");
$failed += report('Grav guides with the newer page names come back identical', sameFiles("$work/renamed", "$work/renamed-back"));

// 2. An Open Course Space course → Docsify → Grav: the same course folder, file for file (its Read Me and LMS page
//    are about the Grav site, so they aren't converted and don't come back)
convert('course2docsify', "$samples/01.cpt363-basic", "$work/course-docsify");
convert('course2grav', "$work/course-docsify", "$work/course-back");
copyFolder("$samples/01.cpt363-basic", "$work/course-expected");
removeFolder("$work/course-expected/20.readme");
removeFolder("$work/course-expected/lms-home");
$failed += report('Grav course comes back identical', sameFiles("$work/course-expected", "$work/course-back/01.cpt363-basic"));

// 3. Docsify guide → Grav → Docsify: the same text for readers (the converter's hidden notes aside)
convert('docsify2grav', "$samples/docsify-guide", "$work/guide-grav");
convert('grav2docsify', "$work/guide-grav", "$work/guide-back", 'single');
$failed += report('Docsify guide comes back with the same text', sameText("$samples/docsify-guide", "$work/guide-back"));

// 4. Docsify course → Grav, then Grav → Docsify → Grav: the second Grav version is the same as the first
convert('course2grav', "$samples/docsify-course", "$work/kit-grav");
$kitCourse = "$work/kit-grav/01.docsify-open-course-starter-kit";   // the course's folder is named after it
convert('course2docsify', $kitCourse, "$work/kit-docsify");
convert('course2grav', "$work/kit-docsify", "$work/kit-grav-again");
$failed += report('Docsify course stays the same after another round trip', sameFiles("$work/kit-grav", "$work/kit-grav-again"));

// 4b. Clean pages (the clean option): no hidden notes are left in any Docsify page
convert('grav2docsify', "$work/guides", "$work/guides-clean", 'clean');
convert('course2docsify', "$samples/01.cpt363-basic", "$work/course-clean", 'clean');
$leftNotes = [];
foreach (["$work/guides-clean", "$work/course-clean"] as $folder) {
    foreach (filesIn($folder) as $file) {
        if (str_ends_with($file, '.md') && preg_match('/<!-- \/?grav/', (string)file_get_contents("$folder/$file")) === 1) {
            $leftNotes[] = "$file still has a hidden note";
        }
        // (an empty page would make Docsify keep the last page's navbar or sidebar)
        if (str_ends_with($file, '.md') && filesize("$folder/$file") === 0) {
            $leftNotes[] = "$file is empty";
        }
    }
}
$failed += report('Clean Docsify pages have no hidden notes', $leftNotes);

// 4c. A clean course moved back to Grav keeps its name, its modules and its home page's own pages (rebuilt from the
// sidebar, the navbar's site title and the home page's cards)
convert('course2grav', "$work/course-clean", "$work/course-clean-back");
$differences = [];
$originalCourse = (string)file_get_contents("$samples/01.cpt363-basic/course.md");
$backCourse = firstOr(glob("$work/course-clean-back/*/course.md"), '');
preg_match("/^title: (.*)$/m", $originalCourse, $originalTitle);
$originalName = '-';
if (isset($originalTitle[1])) {
    $originalName = $originalTitle[1];
}
if ($backCourse === '' || !str_contains((string)file_get_contents($backCourse), $originalName)) {
    $differences[] = 'the course name didn\'t come back';
}
if ($backCourse !== '') {
    $backFolder = dirname($backCourse);
    if (countPages("$samples/01.cpt363-basic/02.modules/*/course-page.md") !== countPages("$backFolder/02.modules/*/course-page.md")) {
        $differences[] = 'not every module came back';
    }
    if (countPages("$samples/01.cpt363-basic/01.home/[0-9]*.[a-z]*/course-page.md") !== countPages("$backFolder/01.home/[0-9]*.[a-z]*/course-page.md")) {
        $differences[] = 'not every page of the home page came back';
    }
}
$failed += report('A clean course moved back keeps its name, modules and home pages', $differences);

// 5. A whole Open Course Space site → Docsify → Grav: its Courses page and both courses, file for file (the course
// from test 2, and the kit's course from test 4)
mkdir("$work/site/00.courses", 0700, true);
file_put_contents("$work/site/00.courses/course-list.md", "---\ntitle: Courses\nvisible: false\n---\n\nTwo **example** courses.\n");
copyFolder("$work/course-expected", "$work/site/01.cpt363-basic");
copyFolder($kitCourse, "$work/site/02.docsify-open-course-starter-kit");
convert('courses2docsify', "$work/site", "$work/site-docsify");
convert('courses2grav', "$work/site-docsify", "$work/site-back");
$failed += report('Open Course Space site comes back identical', sameFiles("$work/site", "$work/site-back"));

// 6. A course organised by weekly units → Docsify → Grav: the same course folder, file for file
convert('course2docsify', "$samples/03.cpt363-advanced", "$work/weeks-docsify");
convert('course2grav', "$work/weeks-docsify", "$work/weeks-back");
$failed += report('Grav course of weekly units comes back identical', sameFiles("$samples/03.cpt363-advanced", "$work/weeks-back/03.cpt363-advanced"));

// 7. A site of several courses made in Docsify (the Docsify-This Courses Site Template, without the converter's
//    notes) → Grav: its Courses page and all three courses; then Grav → Docsify → Grav gives the same Grav files
convert('courses2grav', "$samples/docsify-courses-site", "$work/courses-grav");
$missing = [];
foreach (['00.courses/course-list.md', '01.cpt363-basic/course.md', '02.cpt363-intermediate/course.md', '03.cpt363-advanced/course.md', '01.cpt363-basic/02.modules/05.module-04/course-page.md', '03.cpt363-advanced/02.weekly-units/blog.md', '03.cpt363-advanced/02.weekly-units/week-04/item.md'] as $file) {
    if (!is_file("$work/courses-grav/$file")) {
        $missing[] = "missing: $file";
    }
}
$failed += report('Docsify site of several courses converts to Open Course Space', $missing);
convert('courses2docsify', "$work/courses-grav", "$work/courses-docsify");
convert('courses2grav', "$work/courses-docsify", "$work/courses-grav-again");
$failed += report('Docsify site of several courses stays the same after another round trip', sameFiles("$work/courses-grav", "$work/courses-grav-again"));

// 8. A book from the Grav Pressbooks Converter, on a Books page → Docsify → Grav: the same files (its footnotes and
//    links between pages too). Its cover is portrait, so the Docsify card list shows it whole (card-images-portrait)
convert('grav2docsify', "$samples/pressbooks-book", "$work/book-docsify");
convert('docsify2grav', "$work/book-docsify", "$work/book-back");
$failed += report('A converted Pressbooks book comes back identical', sameFiles("$samples/pressbooks-book", "$work/book-back"));
$differences = [];
if (!str_contains((string)file_get_contents("$work/book-docsify/home.md"), 'card-images-portrait')) {
    $differences[] = 'the Books page\'s card list has no card-images-portrait class';
}
$failed += report('A book cover shows whole on the Docsify Books page', $differences);

// 8b. The same book on its own (single), as in the Docsify sites of one book: the same files again
mkdir("$work/book-single");
copyFolder("$samples/pressbooks-book/10.working-group-guide", "$work/book-single/10.working-group-guide");
convert('grav2docsify', "$work/book-single", "$work/book-single-docsify", 'single');
convert('docsify2grav', "$work/book-single-docsify", "$work/book-single-back");
$failed += report('A converted Pressbooks book on its own comes back identical', sameFiles("$work/book-single", "$work/book-single-back"));

// 9. A course from the Grav Common Cartridge Converter → Docsify → Grav: the same course folder, file for file
convert('course2docsify', "$samples/common-cartridge-course/digital-animation", "$work/cc-docsify");
convert('course2grav', "$work/cc-docsify", "$work/cc-back");
$failed += report('A converted Common Cartridge course comes back identical', sameFiles("$samples/common-cartridge-course/digital-animation", "$work/cc-back/digital-animation"));

// 9b. The same course with an HTML image (<img src="…" width="28">, as course exports use for icons): in Docsify it
//     points to the images folder, and the course comes back to Grav file for file
copyFolder("$samples/common-cartridge-course/digital-animation", "$work/cc-html/digital-animation");
$htmlImagePage = "$work/cc-html/digital-animation/30.modules/02.module-2-beyond-basic-2d-animation/01.a4-sound-bite/course-page.md";
file_put_contents($htmlImagePage, str_replace('![megaphone.jpg](megaphone.jpg)', '<img src="megaphone.jpg" alt="Megaphone" width="28">', file_get_contents($htmlImagePage)));
convert('course2docsify', "$work/cc-html/digital-animation", "$work/cc-html-docsify");
$htmlImageProblems = [];
$docsifyPage = firstOr(glob("$work/cc-html-docsify/*/*sound-bite*.md") ?: glob("$work/cc-html-docsify/*sound-bite*.md"), '');
if (!str_contains((string) @file_get_contents($docsifyPage), '<img src="images/')) {
    $htmlImageProblems[] = "the Docsify page doesn't point the HTML image to the images folder ($docsifyPage)";
}
if (!glob("$work/cc-html-docsify/images/*megaphone.jpg")) {
    $htmlImageProblems[] = 'megaphone.jpg isn\'t in the Docsify images folder';
}
convert('course2grav', "$work/cc-html-docsify", "$work/cc-html-back");
$htmlImageProblems = array_merge($htmlImageProblems, sameFiles("$work/cc-html/digital-animation", "$work/cc-html-back/digital-animation"));
$failed += report('An HTML image in a course moves to images/ in Docsify and comes back', $htmlImageProblems);

// 10. A guide from Docsify Site Starter → Grav: its Glossary (last in the sidebar) becomes the guide's
//     Glossary page with its terms in its settings, its Exercise and Key Takeaways become Grav callouts, and the
//     term on its first page links to the Glossary again in Docsify
convert('docsify2grav', "$samples/jumpstart-guide", "$work/jumpstart-guide-grav");
convert('grav2docsify', "$work/jumpstart-guide-grav", "$work/jumpstart-guide-back", 'single clean');
$differences = [];
$guideFolder = "$work/jumpstart-guide-grav/01.my-open-guide";
$glossaryPage = (string)@file_get_contents("$guideFolder/glossary/default.md");
if (!str_contains($glossaryPage, "term: 'Open educational resource'") || !str_contains($glossaryPage, '[glossary]')) {
    $differences[] = 'the Glossary isn\'t a Glossary page with its term in its settings';
}
if (!str_contains($glossaryPage, "term: 'Open licence'")) {
    $differences[] = 'the Glossary\'s second term isn\'t in its settings';
}
if (glob("$guideFolder/*glossary*/section.md") !== []) {
    $differences[] = 'the Glossary became a section';
}
$calloutPage = (string)@file_get_contents("$guideFolder/01.getting-started/02.how-to-use-it/section-page.md");
if (!str_contains($calloutPage, '[exercise]') || !str_contains($calloutPage, '[key-takeaways]')) {
    $differences[] = 'the Exercise and Key Takeaways didn\'t become Grav callouts';
}
$firstPage = (string)@file_get_contents("$work/jumpstart-guide-back/getting-started/why-this-guide.md");
if (!str_contains($firstPage, '[open educational resource](/glossary.md?id=glossary-open-educational-resource "')) {
    $differences[] = 'the term on the first page doesn\'t link to the Glossary in Docsify';
}
$failed += report('A Jumpstart guide\'s Glossary and callouts move to Grav, and its term still links to the Glossary', $differences);

// 10a. The Glossary's note on adding a term says how it's done in Grav, and in Docsify again on the way back
$differences = [];
if (!str_contains($glossaryPage, "under glossary:") || str_contains($glossaryPage, '<a id="glossary-…">')) {
    $differences[] = 'the Glossary page in Grav still has the Docsify note on adding a term';
}
$glossaryBack = (string)@file_get_contents("$work/jumpstart-guide-back/glossary.md");
if (!str_contains($glossaryBack, 'an <a id="glossary-…"></a> line, the term in bold')) {
    $differences[] = 'the Glossary page back in Docsify doesn\'t have the Docsify note on adding a term';
}
$failed += report('A Glossary\'s note on adding a term fits Grav, and Docsify on the way back', $differences);

// 10a2. An image's size (':size=50%' or ':size=300x200') becomes a style in Grav (a theme can't override it), and its size again in
//       Docsify on the way back; a banner's size is dropped, so it stays a banner
copyFolder("$samples/jumpstart-guide", "$work/sized-guide");
mkdir("$work/sized-guide/images");
copy("$samples/docsify-guide/viktor-forgacs-click-LNwIJHUtED4-unsplash.jpg", "$work/sized-guide/images/photo.jpg");
file_put_contents("$work/sized-guide/putting-it-into-practice/an-example.md",
    "\n![Half width](../images/photo.jpg \":size=50%\")\n\n![Set size](../images/photo.jpg ':size=300x200')\n\n" .
    "![Sized banner](../images/photo.jpg \":class=banner-image :size=50%\")\n", FILE_APPEND);
convert('docsify2grav', "$work/sized-guide", "$work/sized-guide-grav");
convert('grav2docsify', "$work/sized-guide-grav", "$work/sized-guide-back", 'single clean');
$differences = [];
$sizedPage = (string)@file_get_contents("$work/sized-guide-grav/01.my-open-guide/03.putting-it-into-practice/01.an-example/section-page.md");
if (!str_contains($sizedPage, '](photo.jpg?style=width:50%)') || !str_contains($sizedPage, '](photo.jpg?style=width:300px;height:200px)')) {
    $differences[] = 'the images in Grav don\'t have their width (and height) as a style';
}
if (!str_contains($sizedPage, '![Sized banner](photo.jpg?cropZoom=1200,300)')) {
    $differences[] = 'the banner in Grav isn\'t just a banner crop (a banner\'s size is dropped)';
}
$sizedBack = (string)@file_get_contents("$work/sized-guide-back/putting-it-into-practice/an-example.md");
if (!str_contains($sizedBack, ' ":size=50%")') || !str_contains($sizedBack, ' ":size=300x200")')) {
    $differences[] = 'the images back in Docsify don\'t have their size';
}
$failed += report('An image\'s size becomes a style in Grav, and its size again in Docsify', $differences);

// 10a3. A Preface (as Docsify Site Starter makes it: first in the sidebar, with a card that has no number) becomes an
//       unnumbered section in Grav, so its card isn't "Section 1" beside the real Section 1, and it comes back without
//       a number
copyFolder("$samples/jumpstart-guide", "$work/preface-guide");
file_put_contents("$work/preface-guide/preface.md", "# Preface\n\nSay why you wrote this guide.\n");
file_put_contents("$work/preface-guide/_sidebar.md", "- [Preface](preface.md)\n" . file_get_contents("$work/preface-guide/_sidebar.md"));
$home = (string)file_get_contents("$work/preface-guide/home.md");
$home = preg_replace('/<div class="card-list-rows">\n\n/', "<div class=\"card-list-rows\">\n\n<div class=\"card\">\n\n" .
    "## [Preface](preface.md) <!-- {docsify-ignore} -->\n\nWhy this guide was written.\n\n</div>\n\n", $home, 1);
file_put_contents("$work/preface-guide/home.md", $home);
convert('docsify2grav', "$work/preface-guide", "$work/preface-guide-grav");
convert('grav2docsify', "$work/preface-guide-grav", "$work/preface-guide-back", 'single clean');
$differences = [];
$prefaceSection = (string)@file_get_contents("$work/preface-guide-grav/01.my-open-guide/01.preface/section.md");
if (!str_contains($prefaceSection, 'numbered: false') || str_contains($prefaceSection, 'section_number')) {
    $differences[] = 'the Preface in Grav isn\'t an unnumbered section';
}
$firstSection = (string)@file_get_contents("$work/preface-guide-grav/01.my-open-guide/02.getting-started/section.md");
if (!str_contains($firstSection, "section_number: '1'")) {
    $differences[] = 'Getting Started in Grav isn\'t Section 1';
}
$homeBack = (string)@file_get_contents("$work/preface-guide-back/home.md");
if (!preg_match('/<div class="card">\s*(?:!\[[^\n]*\n\s*)?## \[Preface\]/', $homeBack) || !str_contains($homeBack, "Section 1\n\n## [Getting Started]")) {
    $differences[] = 'back in Docsify, the Preface card has a number or Getting Started isn\'t Section 1';
}
$failed += report('A Preface becomes an unnumbered section in Grav, and comes back without a number', $differences);

// 10a4. The site's colour from Docsify Site Starter becomes Grav's Guide Color or Course Color: a Starter Kit's in
//       assets/css/custom.css (not its commented-out examples or its lighter colours for dark mode), a Docsify-This
//       repo's in its README's link
copyFolder("$samples/jumpstart-guide", "$work/colour-guide");
mkdir("$work/colour-guide/assets/css", 0777, true);
file_put_contents("$work/colour-guide/assets/css/custom.css", "/*\n:root {\n    --theme-color: #0B1660;\n}\n*/\n\n" .
    "/* Added by Docsify Site Starter */\n:root {\n  --link-color: #8b1e5c;\n  --theme-color: #8b1e5c;\n}\n" .
    "/* A lighter shade in dark mode */\n@media (prefers-color-scheme: dark) {\n:root:not(.light-embed) {\n" .
    "  --link-color: #bb789e;\n  --theme-color: #bb789e;\n  --button-bg: #8b1e5c;\n}\n}\n");
convert('docsify2grav', "$work/colour-guide", "$work/colour-guide-grav");
copyFolder("$samples/jumpstart-course", "$work/colour-course");
file_put_contents("$work/colour-course/README.md", "\nhttps://docsify-this.net/?basePath=https://example.org/repo&homepage=home.md&link-color=0f766e&link-color-dark-mode=399089\n", FILE_APPEND);
convert('course2grav', "$work/colour-course", "$work/colour-course-grav");
$differences = [];
$guideSettings = (string)@file_get_contents("$work/colour-guide-grav/01.my-open-guide/section-list.md");
if (!str_contains($guideSettings, "navbar_bg_color: '#8b1e5c'")) {
    $differences[] = 'the guide\'s Guide Color isn\'t #8b1e5c';
}
$courseFiles = glob("$work/colour-course-grav/*/course.md");
$courseSettings = '';
if (count($courseFiles) > 0) {
    $courseSettings = (string)file_get_contents($courseFiles[0]);
}
if (!str_contains($courseSettings, "navbar_bg_color: '#0f766e'")) {
    $differences[] = 'the course\'s Course Color isn\'t #0f766e';
}
// (also from theme-color, as older links have it, here as the link's first parameter)
copyFolder("$samples/jumpstart-course", "$work/colour-course-first");
file_put_contents("$work/colour-course-first/README.md", "\nhttps://docsify-this.net/?theme-color=0f766e&basePath=https://example.org/repo\n", FILE_APPEND);
convert('course2grav', "$work/colour-course-first", "$work/colour-course-first-grav");
$courseFiles = glob("$work/colour-course-first-grav/*/course.md");
$courseSettings = '';
if (count($courseFiles) > 0) {
    $courseSettings = (string)file_get_contents($courseFiles[0]);
}
if (!str_contains($courseSettings, "navbar_bg_color: '#0f766e'")) {
    $differences[] = 'with theme-color first in the link, the course\'s Course Color isn\'t #0f766e';
}
$failed += report('The site\'s colour becomes the Guide Color or Course Color in Grav', $differences);

// 10a5. Continue reading (Keep My Place) carries across as Docsify Site Starter writes it: on in a Starter Kit whose
//       index.html loads the plugin (not in a comment), and in a Docsify-This repo whose README link has
//       keep-my-place=true; off otherwise
$keepPlaceCases = [
    'kit-on' => ['index.html', "<script src=\"assets/js/docsify-keep-my-place.js\"></script>\n", true],
    'kit-off' => ['index.html', "<!-- <script src=\"assets/js/docsify-keep-my-place.js\"></script> -->\n", false],
    'link-on' => ['README.md', "https://docsify-this.net/?basePath=https://example.org/repo&keep-my-place=true\n", true],
    'link-off' => ['README.md', "https://docsify-this.net/?basePath=https://example.org/repo&searchbox=true\n", false],
];
$differences = [];
foreach ($keepPlaceCases as $name => $case) {
    copyFolder("$samples/jumpstart-guide", "$work/place-$name");
    file_put_contents("$work/place-$name/" . $case[0], $case[1], FILE_APPEND);
    convert('docsify2grav', "$work/place-$name", "$work/place-$name-grav");
    $guideSettings = (string)@file_get_contents("$work/place-$name-grav/01.my-open-guide/section-list.md");
    $expected = 'keep_my_place: false';
    if ($case[2]) {
        $expected = 'keep_my_place: true';
    }
    if (!str_contains($guideSettings, $expected)) {
        $differences[] = "$name: the guide doesn't have $expected";
    }
}
$failed += report('Continue reading carries across from a Starter Kit or a Docsify-This link', $differences);

// 10a6. The course menu's page of modules is named with the course's own word, from the sidebar's module links
//       ("Week 1 (Jan 4 – 10)" → Weeks, "Unit 1" → Units), and Modules when the links don't share one
$sidebarText = (string)file_get_contents("$samples/jumpstart-course/_sidebar.md");
$menuCases = [
    'weeks' => [$sidebarText, 'Weeks'],
    'units' => [str_replace('[Week ', '[Unit ', $sidebarText), 'Units'],
    'mixed' => [str_replace('[Week 2 ', '[Unit 2 ', $sidebarText), 'Modules'],
];
$differences = [];
foreach ($menuCases as $name => $case) {
    copyFolder("$samples/jumpstart-course", "$work/menu-$name");
    file_put_contents("$work/menu-$name/_sidebar.md", $case[0]);
    convert('course2grav', "$work/menu-$name", "$work/menu-$name-grav");
    $modulesFiles = glob("$work/menu-$name-grav/*/02.modules/module.md");
    $modulesText = '';
    if (count($modulesFiles) > 0) {
        $modulesText = (string)file_get_contents($modulesFiles[0]);
    }
    if (!str_contains($modulesText, 'title: ' . $case[1])) {
        $differences[] = "$name: the course menu's page isn't called " . $case[1];
    }
}
$failed += report('The course menu names the modules with the course\'s own word', $differences);

// 10b. A course from Jumpstart keeps its name in Grav: from its README.md (Docsify-This), or from a Starter Kit's
//      index.html (name: '…'), with its folder named after it; its due-date badges (on the home page and in the schedule)
//      and button to the first week become Open Course Space shortcodes, its weeks get descriptions, and the banner of its
//      first page (the Course Welcome) becomes its card photo
convert('course2grav', "$samples/jumpstart-course", "$work/jumpstart-course-grav");
copyFolder("$samples/jumpstart-course", "$work/jumpstart-kit-course");
unlink("$work/jumpstart-kit-course/README.md");
file_put_contents("$work/jumpstart-kit-course/index.html", "<script>\n  window.\$docsify = {\n    name: 'My Kit Course',\n  };\n</script>\n");
convert('course2grav', "$work/jumpstart-kit-course", "$work/jumpstart-kit-course-grav");
$differences = [];
if (!str_contains((string)@file_get_contents("$work/jumpstart-course-grav/01.my-open-course/course.md"), "title: 'My Open Course'")) {
    $differences[] = 'the course from Docsify-This didn\'t get its name from its README.md';
}
if (!str_contains((string)@file_get_contents("$work/jumpstart-kit-course-grav/01.my-kit-course/course.md"), "title: 'My Kit Course'")) {
    $differences[] = 'the course from a Starter Kit didn\'t get its name from its index.html';
}
$courseFolder = "$work/jumpstart-course-grav/01.my-open-course";
$announcement = (string)@file_get_contents("$courseFolder/01.home/00._announcement/alert.md");
if (!str_contains($announcement, '[badge]Due Fri Jan 8[/badge]')) {
    $differences[] = 'the home page\'s due-date badge didn\'t become a Grav shortcode';
}
// its button to the first week goes to that week's Grav address
if (!str_contains($announcement, '[button label="View Week 1 »" classes="button-rounded" url="/my-open-course/modules/module-01" /]')) {
    $differences[] = 'the home page\'s View Week 1 button doesn\'t go to the week\'s Grav address';
}
$schedule = (string)@file_get_contents("$courseFolder/03.schedule/course-page.md");
if (!str_contains($schedule, "| Add what's due [badge]Fri Jan 8[/badge] |")) {
    $differences[] = 'the schedule\'s due-date badges didn\'t become Grav shortcodes';
}
// its weeks' cards on the Modules page show their first paragraph, not their headings run together
$week = (string)@file_get_contents("$courseFolder/02.modules/02.module-01/course-page.md");
if (!str_contains($week, "description: 'Introduce this week – what it covers and what to do first.'")) {
    $differences[] = 'the first week has no description from its first paragraph';
}
// with its banner photo there, the course's card on the Courses page gets it (from its first page, the Course Welcome,
// as the home page has none)
copyFolder("$samples/jumpstart-course", "$work/jumpstart-photo-course");
mkdir("$work/jumpstart-photo-course/images");
copy("$samples/docsify-guide/viktor-forgacs-click-LNwIJHUtED4-unsplash.jpg", "$work/jumpstart-photo-course/images/course-welcome.jpg");
convert('course2grav', "$work/jumpstart-photo-course", "$work/jumpstart-photo-course-grav");
if (!is_file("$work/jumpstart-photo-course-grav/01.my-open-course/headerimage/course-welcome.jpg")) {
    $differences[] = 'the course didn\'t get its first page\'s banner as its header image';
}
// and back in Docsify, its This Week box is the Starter Kits' card again, with its rounded button
convert('course2docsify', $courseFolder, "$work/jumpstart-course-back", 'clean');
$homeBack = (string)@file_get_contents("$work/jumpstart-course-back/home.md");
if (!str_contains($homeBack, '<blockquote class="announcement announcement-card">')) {
    $differences[] = 'the This Week box didn\'t come back to Docsify in the card style';
}
if (!str_contains($homeBack, ':class=button-rounded')) {
    $differences[] = 'the View Week 1 button didn\'t come back to Docsify rounded';
}
$failed += report('A Jumpstart course keeps its name and folder in Grav, with its badges, button, schedule items, week descriptions and card photo, and comes back with its card box', $differences);


// 10c. Project documentation from Docsify Site Starter: a sidebar group whose first link isn't an Overview (Getting
//      Started → Quick Start, Installation) keeps every link as a page in Grav, its section opening its first page,
//      and comes back as the same group, with no Overview
convert('docsify2grav', "$samples/jumpstart-project", "$work/jumpstart-project-grav");
convert('grav2docsify', "$work/jumpstart-project-grav", "$work/jumpstart-project-back", 'single clean');
$differences = [];
$docsFolder = "$work/jumpstart-project-grav/01.my-project-docs";
foreach (['01.getting-started/01.quick-start', '01.getting-started/02.installation', '02.guides/01.usage', '03.reference/01.configuration'] as $pageFolder) {
    if (!is_file("$docsFolder/$pageFolder/section-page.md")) {
        $differences[] = "there's no $pageFolder page in Grav";
    }
}
$quickStart = (string)@file_get_contents("$docsFolder/01.getting-started/01.quick-start/section-page.md");
if (!str_contains($quickStart, "title: 'Quick Start'")) {
    $differences[] = 'the Quick Start page lost its title';
}
$gettingStarted = (string)@file_get_contents("$docsFolder/01.getting-started/section.md");
if (!str_contains($gettingStarted, 'redirect: /my-project-docs/getting-started/quick-start')) {
    $differences[] = 'the Getting Started section doesn\'t open its first page';
}
$sidebarBack = (string)@file_get_contents("$work/jumpstart-project-back/_sidebar.md");
if (!str_contains($sidebarBack, "- Getting Started\n  - [Quick Start](getting-started/quick-start.md)\n  - [Installation](getting-started/installation.md)")) {
    $differences[] = "the Getting Started group didn't come back the same:\n" . $sidebarBack;
}
if (str_contains($sidebarBack, '[Overview]')) {
    $differences[] = 'the sidebar came back with an Overview link';
}
// a guide's groups still start with their Overview, as the section's own page
if (!is_file("$work/jumpstart-guide-grav/01.my-open-guide/01.getting-started/01.why-this-guide/section-page.md")) {
    $differences[] = 'a guide\'s first page after its Overview moved';
}
$failed += report('Project documentation\'s groups keep their first page in Grav, and come back with no Overview', $differences);


// 10d. A workshop from Docsify Site Starter moves as a course: its menu of sessions is named Sessions, its regular-style
//      check icons get Font Awesome 4's name (check-circle-o, as circle-check-o doesn't exist), and its large icon
//      keeps its size in Grav and back in Docsify
mkdir("$work/jumpstart-workshop-grav");
convert('course2grav', "$samples/jumpstart-workshop", "$work/jumpstart-workshop-grav");
$differences = [];
$workshopFolder = "$work/jumpstart-workshop-grav/01.my-open-workshop";
if (!str_contains((string)@file_get_contents("$workshopFolder/02.modules/module.md"), 'title: Sessions')) {
    $differences[] = 'the menu of sessions isn\'t named Sessions';
}
$workshopHome = (string)@file_get_contents("$workshopFolder/01.home/course-page.md");
if (!str_contains($workshopHome, '[fa="check-circle-o"][/fa]')) {
    $differences[] = 'the check icons aren\'t check-circle-o';
}
if (!str_contains($workshopHome, '[fa="chalkboard-user" extras="2x"][/fa]')) {
    $differences[] = 'the large icon lost its size in Grav';
}
convert('course2docsify', $workshopFolder, "$work/jumpstart-workshop-back");
if (!str_contains((string)@file_get_contents("$work/jumpstart-workshop-back/home.md"), ':fas fa-chalkboard-user fa-fw fa-2x:')) {
    $differences[] = 'the large icon lost its size back in Docsify';
}
$failed += report('A Jumpstart workshop\'s menu is named Sessions, and its icons show in Grav at their size', $differences);

// Site Starter's lines that hide the Table of Contents on a home page are left out: the same pages as without them
$differences = [];
foreach (['jumpstart-course', 'jumpstart-workshop'] as $sample) {
    copyFolder("$samples/$sample", "$work/$sample-no-toc");
    file_put_contents("$work/$sample-no-toc/home.md", "\n<!-- Hides the Table of Contents on this page -->\n<style>aside.nav { display: none !important; } section.content { justify-content: start !important; }</style>\n", FILE_APPEND);
    convert('course2grav', "$work/$sample-no-toc", "$work/$sample-no-toc-grav");
    $differences = array_merge($differences, sameFiles("$work/$sample-grav", "$work/$sample-no-toc-grav"));
}
$failed += report('The lines that hide a home page\'s Table of Contents are left out in Grav', $differences);

// 10e. A workshop with one session is a course too (a guide isn't), its buttons go to its Grav pages, and its link to
//      the Contact page goes to the home page, where the course sidebar shows those details
convert('course2grav', "$samples/jumpstart-workshop-one-session", "$work/one-session-grav");
$differences = [];
if (!CourseDocsifyReader::isDocsifyCourse("$samples/jumpstart-workshop-one-session")) {
    $differences[] = 'the workshop isn\'t seen as a course';
}
foreach (['docsify-guide', 'jumpstart-guide', 'jumpstart-project'] as $guide) {
    if (CourseDocsifyReader::isDocsifyCourse("$samples/$guide")) {
        $differences[] = "$guide is seen as a course";
    }
}
$workshopFolder = "$work/one-session-grav/01.my-open-workshop";
if (!str_contains((string)@file_get_contents("$workshopFolder/02.modules/module.md"), 'title: Sessions')) {
    $differences[] = 'the menu of sessions isn\'t named Sessions';
}
if (!str_contains((string)@file_get_contents("$workshopFolder/01.home/course-page.md"), 'url="/my-open-workshop/modules/welcome"')) {
    $differences[] = 'the home page\'s button doesn\'t go to the Welcome page';
}
if (!str_contains((string)@file_get_contents("$workshopFolder/03.setup/course-page.md"), '[Contact](/my-open-workshop/home)')) {
    $differences[] = 'the Contact link doesn\'t go to the home page';
}
// a Contact link added in Docsify, after the workshop came from Grav, goes there too
convert('course2docsify', $workshopFolder, "$work/one-session-docsify");
file_put_contents("$work/one-session-docsify/resources.md", "\nSee [Contact](contact.md).\n", FILE_APPEND);
convert('course2grav', "$work/one-session-docsify", "$work/one-session-back");
if (!str_contains((string)@file_get_contents("$work/one-session-back/01.my-open-workshop/04.resources/course-page.md"), '[Contact](/my-open-workshop/home)')) {
    $differences[] = 'a Contact link added in Docsify doesn\'t go to the home page';
}
// its checklist's ticked boxes aren't reported as shortcodes
if (Callouts::unknownShortcodes("- [x] Ticked\n") !== [] || Callouts::unknownShortcodes("[poll]\n") !== ['poll']) {
    $differences[] = 'a ticked box is reported as a shortcode';
}
$failed += report('A workshop with one session moves as a course, with its buttons and Contact link', $differences);

// 10f. A guide's buttons to its own pages go to their Grav pages
copyFolder("$samples/jumpstart-guide", "$work/button-guide");
file_put_contents("$work/button-guide/getting-started/why-this-guide.md", "\n[Glossary](glossary.md ':class=button')\n", FILE_APPEND);
convert('docsify2grav', "$work/button-guide", "$work/button-guide-grav");
$differences = [];
$page = (string)@file_get_contents(firstOr(glob("$work/button-guide-grav/*/01.getting-started/01.why-this-guide/section-page.md"), ''));
if (preg_match('/\[button label="Glossary" url="\/[a-z-]+\/glossary" \/\]/', $page) !== 1) {
    $differences[] = 'the button doesn\'t go to the Glossary page';
}
$failed += report('A guide\'s buttons go to its Grav pages', $differences);

// Files saved with Windows line endings convert the same: sites that came from Grav (with their hidden notes), and
// sites made in Docsify
$sites = [
    'guides-docsify' => ['docsify2grav', "$work/guides-docsify"],
    'site-docsify' => ['courses2grav', "$work/site-docsify"],
    'docsify-course' => ['course2grav', "$samples/docsify-course"],
    'docsify-courses-site' => ['courses2grav', "$samples/docsify-courses-site"],
    'jumpstart-guide' => ['docsify2grav', "$samples/jumpstart-guide"],
    'jumpstart-workshop' => ['course2grav', "$samples/jumpstart-workshop"],
];
$differences = [];
foreach ($sites as $name => $site) {
    copyFolder($site[1], "$work/windows-$name");
    useWindowsLineEndings("$work/windows-$name");
    convert($site[0], $site[1], "$work/usual-$name-grav");
    convert($site[0], "$work/windows-$name", "$work/windows-$name-grav");
    foreach (sameFiles("$work/usual-$name-grav", "$work/windows-$name-grav") as $difference) {
        $differences[] = "$name: $difference";
    }
}
$failed += report('Windows line endings convert the same', $differences);

removeFolder($work);
if ($failed === 0) {
    echo "\nAll checks passed.\n";
    exit(0);
}
echo "\n$failed check(s) failed.\n";
exit(1);

// ---- helpers ----

// Changes a folder's Markdown files to Windows line endings
function useWindowsLineEndings(string $folder): void
{
    foreach (filesIn($folder) as $file) {
        if (str_ends_with($file, '.md')) {
            $text = str_replace("\r\n", "\n", (string)file_get_contents("$folder/$file"));
            file_put_contents("$folder/$file", str_replace("\n", "\r\n", $text));
        }
    }
}

// Turns on a page's Published setting (published: false → published: true)
function switchOn(string $file): void
{
    $text = (string)file_get_contents($file);
    file_put_contents($file, str_replace("\npublished: false\n", "\npublished: true\n", $text));
}

// Runs one conversion with the converter's own command-line tool
function convert(string $direction, string $from, string $to, string $option = ''): void
{
    $command = 'php -d display_errors=0 ' . escapeshellarg(dirname(__DIR__) . '/cli-test.php') . ' ' . $direction . ' '
        . escapeshellarg($from) . ' ' . escapeshellarg($to);
    if ($option !== '') {
        $command .= ' ' . $option;
    }
    $command .= ' 2>&1';
    exec($command, $output, $status);
    if ($status !== 0 && !is_dir($to)) {
        echo "Conversion failed: $direction $from\n" . implode("\n", $output) . "\n";
    }
}

// Prints one check's result, with up to 10 differences; returns 1 if it failed
// The first of a list (such as glob()'s files), or $default when it's empty or glob() failed
function firstOr($list, string $default): string
{
    if (isset($list[0])) {
        return $list[0];
    }
    return $default;
}

function countPages(string $pattern): int
{
    return count(glob($pattern));
}

function report(string $name, array $differences): int
{
    if (count($differences) === 0) {
        echo "passed  $name\n";
        return 0;
    }
    echo "FAILED  $name (" . count($differences) . " differences)\n";
    foreach (array_slice($differences, 0, 10) as $difference) {
        echo "          $difference\n";
    }
    return 1;
}

// Every file in both folders, compared byte for byte (a missing last line break doesn't count)
function sameFiles(string $original, string $back): array
{
    $differences = [];
    $a = filesIn($original);
    $b = filesIn($back);
    foreach (array_diff($a, $b) as $file) {
        $differences[] = "missing: $file";
    }
    foreach (array_diff($b, $a) as $file) {
        $differences[] = "added: $file";
    }
    foreach (array_intersect($a, $b) as $file) {
        if (rtrim(file_get_contents("$original/$file")) !== rtrim(file_get_contents("$back/$file"))) {
            $differences[] = "changed: $file";
        }
    }
    return $differences;
}

// Every file that came back, compared with the original (a missing last line break doesn't count), and the files
// that must come back; files that weren't converted aren't checked
function sameReturnedFiles(string $original, string $back, array $mustReturn): array
{
    $differences = [];
    $returned = filesIn($back);
    foreach (array_diff($mustReturn, $returned) as $file) {
        $differences[] = "missing: $file";
    }
    foreach ($returned as $file) {
        if (!is_file("$original/$file")) {
            $differences[] = "added: $file";
        } elseif (rtrim(file_get_contents("$original/$file")) !== rtrim(file_get_contents("$back/$file"))) {
            $differences[] = "changed: $file";
        }
    }
    return $differences;
}

// Each Markdown page's text, without the converter's hidden notes (<!-- grav… -->) and blank lines
function sameText(string $original, string $back): array
{
    $differences = [];
    foreach (filesIn($original) as $file) {
        if (!str_ends_with($file, '.md')) {
            continue;
        }
        if (!is_file("$back/$file")) {
            $differences[] = "missing: $file";
        } elseif (visibleText("$original/$file") !== visibleText("$back/$file")) {
            $differences[] = "changed: $file";
        }
    }
    return $differences;
}

function visibleText(string $path): array
{
    $text = preg_replace('/<!-- \/?grav.*?-->/s', '', str_replace("\r\n", "\n", file_get_contents($path)));
    // a card title as a Markdown link (which works on GitHub too) reads the same as Docsify's own link:
    // ## [Title](page.md) <!-- {docsify-ignore} --> → <h2><a href="#/page">Title</a></h2>, with or without a leading /
    $text = preg_replace('/^## \[([^\]]+)\]\(\/?([^)\s]+)\.md\)(.*?) <!-- \{docsify-ignore\} -->$/m', '<h2><a href="#/$2">$1</a>$3</h2>', $text);
    $lines = [];
    foreach (explode("\n", $text) as $line) {
        if (trim($line) !== '') {
            $lines[] = rtrim($line);
        }
    }
    return $lines;
}

// A folder's files, as paths inside it (the converter's notes and hidden system files left out)
function filesIn(string $folder): array
{
    $files = [];
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS));
    foreach ($items as $item) {
        $name = $item->getFilename();
        if ($name === 'bridge-notes.txt' || str_starts_with($name, '.')) {
            continue;
        }
        $files[] = substr($item->getPathname(), strlen($folder) + 1);
    }
    sort($files);
    return $files;
}

// Deletes the test's own temporary folder (and only a folder it made)
function removeFolder(string $folder): void
{
    if (!str_contains($folder, 'converter-round-trip-')) {
        return;
    }
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        if ($item->isDir()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }
    rmdir($folder);
}

// A copy of a folder and everything in it
function copyFolder(string $from, string $to): void
{
    mkdir($to, 0777, true);
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($items as $item) {
        $target = $to . '/' . substr($item->getPathname(), strlen($from) + 1);
        if ($item->isDir()) {
            mkdir($target, 0777, true);
        } else {
            copy($item->getPathname(), $target);
        }
    }
}
