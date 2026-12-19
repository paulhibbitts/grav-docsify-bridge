<?php
namespace OPG;

// Writes an Open Course Space course as a Docsify course, laid out like the Docsify Open Course Starter Kit and shown
// like the course in Grav: home.md (with the course's header image and name), a page per module and menu page,
// images/, _sidebar.md (modules and LMS links), _navbar.md and any _footer.md. Hidden notes keep what's needed to go back
// to the same Grav pages (see CourseDocsifyReader).
class CourseDocsifyWriter
{
    // the first line of the Modules page the converter makes, so the way back knows to skip it
    public const MODULES_PAGE_MARKER = '<!-- grav:modules-page -->';

    // Links that only work on the Grav site, and anything else worth checking (for bridge-notes.txt)
    public array $warnings = [];
    // the header image's address in the course's images/ ('' when it has none), for its card on the Courses page
    public string $bannerImage = '';

    private string $pagesDir;
    private string $out;
    private string $siteUrl;
    // each converted page's Grav address => its Docsify file
    private array $addresses = [];
    // image name in images/ => the file it was copied from
    private array $copiedImages = [];
    // the links converted since the last hidden note was written, as [Docsify address, Grav address as written]
    private array $pageLinks = [];
    // the course's address on the Grav site, e.g. '/cpt363-basic' (its pages' addresses start with it)
    private string $course = '';
    // in a site of several courses, the course's folder in Docsify, e.g. 'cpt363-basic/': links between pages start at
    // the site's top, so they start with it ('' for a course on its own)
    private string $top = '';
    // the card lists' line limit, from the Modules page's Description Line Limit: ' card-lines-2' (as Grav's default),
    // ' card-lines-3', or '' for no limit
    private string $cardLines = '';

    public function write(Site $site, string $pagesDir, string $out, string $siteUrl = '', string $top = ''): void
    {
        $this->top = $top;
        $this->bannerImage = '';
        $this->pagesDir = $pagesDir;
        $this->out = $out;
        $this->siteUrl = $siteUrl;
        $this->warnings = [];
        $this->copiedImages = [];
        $modulesPage = $site->modulesPage;
        $this->course = '/' . Helpers::slugFromFolder($site->courseFolder);
        $lineLimits = [0 => '', 2 => ' card-lines-2', 3 => ' card-lines-3'];
        $lineLimit = (int)Helpers::valueOr($modulesPage->meta, 'card_description_lines', 2);
        $this->cardLines = Helpers::valueOr($lineLimits, $lineLimit, ' card-lines-2');

        // every page's address first, so links between them are converted. The Modules page gets a page of its own
        // only when it has module cards worth showing (see hasModuleCards()); otherwise links to it go to the course home.
        $modulesPath = $this->course . '/' . $modulesPage->slug();
        $modulesFile = 'home.md';
        if (self::hasModuleCards($modulesPage)) {
            $modulesFile = $modulesPage->slug() . '.md';
        }
        $this->addresses = [$this->course => 'home.md', $this->course . '/home' => 'home.md', $modulesPath => $modulesFile];
        foreach ($modulesPage->children as $module) {
            $this->addresses[$modulesPath . '/' . $module->slug()] = $module->slug() . '.md';
            foreach ($module->children as $page) {
                $this->addresses[$modulesPath . '/' . $module->slug() . '/' . $page->slug()] = self::modulePageFile($module, $page);
            }
        }
        foreach ($site->coursePages as $page) {
            $this->addresses[$this->course . '/' . $page->slug()] = $page->slug() . '.md';
        }
        foreach (self::homePages($site) as $page) {
            $this->addresses[$this->course . '/home/' . $page->slug()] = 'home-' . $page->slug() . '.md';
        }

        foreach ($modulesPage->children as $module) {
            $this->writeModule($module, $modulesPath);
            foreach ($module->children as $page) {
                $this->writeModulePage($page, $module, $modulesPath);
            }
        }
        $this->writeHome($site, $modulesPage);
        if ($modulesFile !== 'home.md') {
            $this->writeModulesPage($modulesPage, $modulesFile);
        }
        foreach (self::homePages($site) as $page) {
            $this->writeHomePage($page);
        }

        // the course's name first, as the site's title (Docsify-This shows it on phones, where the sidebar starts closed)
        $navbar = ['- [' . $site->coursePage->title() . '](home.md ":class=site-title")'];
        if ($this->top !== '') {
            // in a site of several courses, a Home link to the course's home page (the site title shows only on phones)
            $navbar[] = '- [Home](home.md)';
        }
        // the Modules page first (it comes before the menu pages in Grav's order), then the menu pages
        if ($modulesFile !== 'home.md') {
            $navbar[] = '- [' . $modulesPage->title() . '](' . $modulesFile . ')';
        }
        foreach ($site->coursePages as $page) {
            $this->writeMenuPage($page);
            $navbar[] = '- [' . $page->title() . '](' . $page->slug() . '.md)';
        }
        $sidebarGroups = [];
        if ($site->courseSidebar !== null) {
            $sidebarGroups = $this->writeContact($site->courseSidebar);
            if (is_file($this->out . '/contact.md')) {
                $navbar[] = '- [Contact](contact.md)';
            }
        }
        $this->writeFile('_navbar.md', implode("\n", $navbar));
        $this->writeSidebar($site, $sidebarGroups);
        // the course's footer, unless it only credits Grav (then it's kept in the home page's note, see courseNote())
        if ($site->courseFooter !== null && !self::isGravCredit($site->courseFooter)) {
            $footer = trim($this->convert($this->withImagesFolder($site->courseFooter), $this->course, '_footer.md'));
            $this->writeFile('_footer.md', implode("\n", [$this->note($site->courseFooter), '', $footer]));
        }
    }

    // A footer that says the site was built with Grav (as the skeletons' footers do: they link to getgrav.org), which
    // isn't true of the Docsify copy
    private static function isGravCredit(Page $footer): bool
    {
        return str_contains(strtolower($footer->body), 'getgrav.org');
    }

    // A module's page, as Open Course Space shows it: the module's title as its heading, then its header image (with
    // its credit), its description and any learning objectives, then its text
    private function writeModule(Page $module, string $modulesPath): void
    {
        $file = $module->slug() . '.md';
        $gravPath = $modulesPath . '/' . $module->slug();
        $head = ['# ' . $module->title()];
        $headerImage = $this->headerImage($module);
        if ($headerImage !== '') {
            $head[] = '';
            $head[] = '![' . $module->setting('header_image_alt_text') . '](' . self::imageAddress($headerImage) . ' \':class=banner-image\')';
            if ($module->setting('header_image_credit') !== '') {
                $credit = $module->setting('header_image_credit');
                if ($module->setting('header_image_creditlink') !== '') {
                    $credit = '[' . $credit . '](' . $module->setting('header_image_creditlink') . ')';
                }
                $head[] = '';
                $head[] = '<small>Photo: ' . $credit . '</small>';
            }
        }
        // the description as a ## heading, left out of the sidebar's list of the page's sections
        // ({docsify-ignore}); a copy of it as the text's first heading is hidden (see withoutRepeatedHeading())
        $description = $module->setting('description');
        $body = $this->withImagesFolder($module);
        if ($module->file === 'item.md') {
            $body = self::withoutWeekSummary($body);
        }
        if ($description !== '') {
            $body = $this->withoutRepeatedHeading($body, $description);
        }
        // (not when the text has it anyway, as when an LMS module's description is its first paragraph: Grav shows
        // a description only on the module's card, so the page would repeat it)
        if ($description !== '' && !self::textHas($body, $description)) {
            $head[] = '';
            $head[] = '## ' . $description . ' <!-- {docsify-ignore} -->';
        }
        if ($module->setting('learning_objectives') !== '') {
            $head[] = '';
            $head[] = Callouts::quote('TIP', 'Learning Objectives', $module->setting('learning_objectives'));
        }
        $body = $this->convert($body, $gravPath, $file);
        $lines = array_merge([$this->note($module), ''], Helpers::generated($head), ['', trim($body)]);
        // the module's pages, after its text, as Grav lists them: a card each, with its description
        $cards = $this->modulePageCards($module);
        if (count($cards) > 0) {
            $lines = array_merge($lines, ['', ''], Helpers::generated(array_merge(['<div class="card-list-rows' . $this->cardLines . '">', ''], $cards, ['</div>'])));
        }
        $this->writeFile($file, implode("\n", $lines));
    }

    // A week's summary (its text above ===) is shown only in Open Course Space's Weekly Units list, not on the week's
    // own page, so its lines are kept in hidden notes, as Grav-only text is, and come back on the way to Grav
    private static function withoutWeekSummary(string $body): string
    {
        $parts = preg_split('/(?<=\n\n)(?====[ \t]*(?:\n|$))/', $body, 2);
        if (count($parts) < 2) {
            return $body;
        }
        $lines = explode("\n", $parts[0]);
        foreach ($lines as $number => $line) {
            if (trim($line) !== '') {
                $lines[$number] = Embeds::hiddenLine($line);
            }
        }
        return implode("\n", $lines) . $parts[1];
    }

    // A card for each page inside a module that's shown (not hidden or unpublished): its title, and its description
    // if it has one
    private function modulePageCards(Page $module): array
    {
        $cards = [];
        foreach ($module->children as $page) {
            if (Helpers::valueOr($page->meta, 'visible', true) === false || Helpers::valueOr($page->meta, 'published', true) === false) {
                continue;
            }
            $pageFile = basename(self::modulePageFile($module, $page), '.md');
            $cards = array_merge($cards, ['<div class="card">', '', Helpers::cardTitle($this->top . $pageFile, $page->title(), $this->top === ''), '']);
            if ($page->setting('description') !== '') {
                $cards = array_merge($cards, [$page->setting('description'), '']);
            }
            $cards[] = '</div>';
            $cards[] = '';
        }
        return $cards;
    }

    // A Modules page whose modules have a description or card image (Image setting) to show, as Grav's Modules page does
    // (a Weekly Units page, or modules with only a title, would add little to the sidebar's list)
    private static function hasModuleCards(Page $modulesPage): bool
    {
        if ($modulesPage->file !== 'module.md') {
            return false;
        }
        foreach (self::listedModules($modulesPage) as $module) {
            if ($module->setting('description') !== '' || $module->setting('image') !== '') {
                return true;
            }
        }
        return false;
    }

    // The modules that are shown (not hidden or unpublished)
    private static function listedModules(Page $modulesPage): array
    {
        $modules = [];
        foreach ($modulesPage->children as $module) {
            if (Helpers::valueOr($module->meta, 'visible', true) !== false && Helpers::valueOr($module->meta, 'published', true) !== false) {
                $modules[] = $module;
            }
        }
        return $modules;
    }

    // The Modules page, as Grav shows it: its title and description, then a card for each module, with its Image
    // setting's picture (if any), title and description, as many in a row as the page's Cards Per Row (2 if not set).
    // It's all made by the converter: the page's settings are kept in the sidebar's note, so the marker at the top
    // tells the way back to skip this page.
    private function writeModulesPage(Page $modulesPage, string $file): void
    {
        $head = ['# ' . $modulesPage->title()];
        if ($modulesPage->setting('description') !== '') {
            $head = array_merge($head, ['', $modulesPage->setting('description')]);
        }
        // which parts any card has: a card without one gets an empty space for it, so the cards line up in rows
        $modules = self::listedModules($modulesPage);
        $images = [];
        $withImages = false;
        $withDescriptions = false;
        foreach ($modules as $module) {
            $images[$module->slug()] = '';
            if ($module->setting('image') !== '') {
                $images[$module->slug()] = $this->copyImage($module, $module->setting('image'));
            }
            $withImages = $withImages || $images[$module->slug()] !== '';
            $withDescriptions = $withDescriptions || $module->setting('description') !== '';
        }
        $cards = [];
        foreach ($modules as $module) {
            $card = ['<div class="card">', ''];
            $image = $images[$module->slug()];
            if ($image !== '') {
                // a decorative image (empty alt text, no link): the card's one link is its title
                $card = array_merge($card, ['![](' . $image . ' ":no-zoom")', '']);
            } elseif ($withImages) {
                $card = array_merge($card, ['<p></p>', '']);
            }
            $card = array_merge($card, [Helpers::cardTitle($this->top . $module->slug(), $module->title(), $this->top === ''), '']);
            if ($module->setting('description') !== '') {
                $card = array_merge($card, [$module->setting('description'), '']);
            } elseif ($withDescriptions) {
                $card = array_merge($card, ['<p></p>', '']);
            }
            $cards = array_merge($cards, $card, ['</div>', '']);
        }
        $listClasses = [1 => 'card-list-rows', 2 => 'card-list', 3 => 'card-list-sections'];
        $perRow = (int)Helpers::valueOr($modulesPage->meta, 'cards_per_row', 2);
        $listClass = Helpers::valueOr($listClasses, $perRow, 'card-list');
        // portrait module images are shown whole, as Grav does (the images are already copied into images/)
        $imageFiles = [];
        foreach (array_filter($images) as $image) {
            $imageFiles[] = $this->out . '/' . $image;
        }
        $listClass .= Helpers::portraitCardsClass($imageFiles);
        $lines = array_merge([self::MODULES_PAGE_MARKER, ''], Helpers::generated(array_merge($head, ['', '<div class="' . $listClass . $this->cardLines . '">', ''], $cards, ['</div>'])));
        $this->writeFile($file, implode("\n", $lines));
    }

    // Whether the start of the text has these words (within its first few hundred characters, where a module's
    // first paragraph is), ignoring hidden notes, Markdown marks (**, #, > …), spacing and case
    private static function textHas(string $text, string $words): bool
    {
        $plain = function (string $value): string {
            $value = preg_replace('/<!--.*?-->/s', '', $value);
            // (a link counts as its words, as a description taken from the first paragraph has them)
            $value = preg_replace('/!?\[([^\]]*)\]\([^)]*\)/', '$1', $value);
            $value = preg_replace('/[*_#>`]+/', '', $value);
            return mb_strtolower(trim(preg_replace('/\s+/', ' ', $value)));
        };
        $words = $plain(rtrim($words, '….'));
        $start = mb_substr($plain($text), 0, mb_strlen($words) + 500);
        return $words !== '' && str_contains($start, $words);
    }

    // A page inside a module (such as an item from an LMS course): its title as its heading, then its text. It's
    // named after its module, beside the other pages, so its images and links work as on the module's page.
    private function writeModulePage(Page $page, Page $module, string $modulesPath): void
    {
        $file = self::modulePageFile($module, $page);
        $gravPath = $modulesPath . '/' . $module->slug() . '/' . $page->slug();
        $head = ['# ' . $page->title()];
        $body = $this->convert($this->withImagesFolder($page), $gravPath, $file);
        $lines = array_merge([$this->note($page), ''], Helpers::generated($head), ['', trim($body)]);
        $this->writeFile($file, implode("\n", $lines));
    }

    // A page inside a module's Docsify file: 'module-', the module's and page's numbers (from their Grav folders),
    // then the page's name, so names stay short however long the module's title is.
    // Example: '02.module-2-considering-…' and '01.considering-the-online-context'
    // → 'module-02-01-considering-the-online-context.md'
    private static function modulePageFile(Page $module, Page $page): string
    {
        return 'module-' . self::folderNumber($module) . '-' . self::folderNumber($page) . '-' . $page->slug() . '.md';
    }

    // A page's number from its Grav folder ('02.module-2' → '02'), or '00' when its folder has none
    private static function folderNumber(Page $page): string
    {
        if (preg_match('/^(\d+)\./', basename($page->folder), $found) === 1) {
            return $found[1];
        }
        return '00';
    }

    // '## **What is usability?**' at the start of the text, when the description is 'What is usability?', is kept as
    // a hidden note (the description is shown above it). When that was the text's only ## heading, its ### headings
    // move up to ##, so the sidebar lists the page's sections; the note says so, for the way back.
    private function withoutRepeatedHeading(string $body, string $title): string
    {
        $text = ltrim($body, "\n");
        $firstLine = strtok($text, "\n");
        if ($firstLine === false || preg_match('/^(#{1,6})\s+(.+?)\s*$/', $firstLine, $found) !== 1) {
            return $body;
        }
        if (trim($found[2], " *_") !== trim($title, " *_")) {
            return $body;
        }
        $rest = substr($text, strlen($firstLine));
        $codeParts = [];
        $restWithoutCode = Helpers::hideCode($rest, $codeParts);
        if ($found[1] === '##' && preg_match('/^##\s/m', $restWithoutCode) !== 1 && preg_match('/^###\s/m', $restWithoutCode) === 1) {
            $restWithoutCode = preg_replace('/^#(#{2,6}\s)/m', '$1', $restWithoutCode);
            return Embeds::hiddenLine($firstLine, true) . Helpers::showCode($restWithoutCode, $codeParts);
        }
        return Embeds::hiddenLine($firstLine) . $rest;
    }

    // The course home, shown as in Grav: the course's header image and its name, then the home page's own text with
    // each part it shows ([plugin:page-inject](../home/_part)) in its place – this week's reminders (an alert box in
    // Grav) in the Starter Kits' announcement box. Without a home page, the Modules page's title and description.
    // Its hidden note also keeps the course's settings and header image, for the way back.
    private function writeHome(Site $site, Page $modulesPage): void
    {
        $home = $site->courseHome;
        $extra = array_merge($this->siteNote(), $this->courseNote($site));
        $banner = $this->banner($site->headerImage);
        if ($home === null) {
            $head = ['# ' . $modulesPage->title()];
            if ($modulesPage->setting('description') !== '') {
                $head = array_merge($head, ['', $modulesPage->setting('description')]);
            }
            if (trim($modulesPage->body) !== '') {
                $extra['body'] = trim($modulesPage->body);
            }
            $lines = array_merge([$this->note($modulesPage, $extra), ''], Helpers::generated(array_merge($banner, $head, self::licenseLine($site))));
            $this->writeFile('home.md', implode("\n", $lines));
            return;
        }
        $parts = [];
        foreach ($home->children as $part) {
            $parts[$part->slug()] = $part;
        }
        // the home page's own text (anything besides its parts) is converted like any other page, a stretch at a time
        $ownText = [];
        $sections = [];
        // the links in the home page's own text, kept apart from each part's links
        $homeLinks = [];
        // (the home page's own images go in images/ too, as other pages' do)
        foreach (explode("\n", $this->withImagesFolder($home)) as $line) {
            if (preg_match('/^\[plugin:page-inject\]\(\.\.\/[^)]*\/([^\/)]+)\)\s*$/', trim($line), $found) === 1 && isset($parts[$found[1]])) {
                $sections[] = $this->ownHomeText($ownText);
                $ownText = [];
                $homeLinks = array_merge($homeLinks, $this->pageLinks);
                $this->pageLinks = [];
                $sections[] = implode("\n", $this->homePart($parts[$found[1]], trim($line)));
                continue;
            }
            $ownText[] = $line;
        }
        $sections[] = $this->ownHomeText($ownText);
        $this->pageLinks = array_merge($homeLinks, $this->pageLinks);
        // the course's name as the page's heading, as Open Course Space shows it. Its note comes last, so it holds the
        // links of its own text.
        $title = $home->title();
        if ($site->coursePage !== null) {
            $title = $site->coursePage->title();
        }
        $head = array_merge([$this->note($home, $extra), ''], Helpers::generated(array_merge($banner, ['# ' . $title])), ['']);
        // the home page's own pages, as cards after its text, as Grav shows them
        $cards = [];
        foreach (self::homePages($site) as $page) {
            $cards = array_merge($cards, ['<div class="card">', '', Helpers::cardTitle($this->top . 'home-' . $page->slug(), $page->title(), $this->top === ''), '']);
            if ($page->setting('description') !== '') {
                $cards = array_merge($cards, [$page->setting('description'), '']);
            }
            $cards[] = '</div>';
            $cards[] = '';
        }
        if (count($cards) > 0) {
            $sections[] = "\n\n" . implode("\n", Helpers::generated(array_merge(['<div class="card-list-rows' . $this->cardLines . '">', ''], $cards, ['</div>'])));
        }
        $license = self::licenseLine($site);
        if (count($license) > 0) {
            $sections[] = "\n\n" . implode("\n", Helpers::generated(array_slice($license, 1)));
        }
        $this->writeFile('home.md', implode("\n", $head) . implode("\n", $sections));
    }

    // The course's licence, as Open Course Space shows it when Show OER Attribution is on: its attribution text, or
    // 'Licensed under' its licence (linked when it has an address). Starts with an empty line; none without a licence.
    private static function licenseLine(Site $site): array
    {
        $course = $site->coursePage;
        if ($course === null || Helpers::valueOr($course->meta, 'show_oer_attribution', false) !== true) {
            return [];
        }
        if ($course->setting('attribution_text') !== '') {
            return ['', $course->setting('attribution_text')];
        }
        $license = $course->setting('license');
        if ($license === '') {
            return [];
        }
        if ($course->setting('license_url') !== '') {
            $license = '[' . $license . '](' . $course->setting('license_url') . ')';
        }
        return ['', 'Licensed under ' . $license . '.'];
    }

    // The home page's own pages (not the parts it shows): a course's welcome pages, for example
    private static function homePages(Site $site): array
    {
        if ($site->courseHome === null) {
            return [];
        }
        $pages = [];
        foreach ($site->courseHome->children as $page) {
            if ($page->kind === 'home-page') {
                $pages[] = $page;
            }
        }
        return $pages;
    }

    // One of the home page's own pages: its title as its heading, then its text
    private function writeHomePage(Page $page): void
    {
        $file = 'home-' . $page->slug() . '.md';
        $body = $this->convert($this->withImagesFolder($page), $this->course . '/home/' . $page->slug(), $file);
        $lines = array_merge([$this->note($page), ''], Helpers::generated(['# ' . $page->title()]), ['', trim($body)]);
        $this->writeFile($file, implode("\n", $lines));
    }

    // The course's settings (course.md), header image (headerimage/) and footer (footer/), exactly as written, for the
    // home page's note
    private function courseNote(Site $site): array
    {
        $note = ['course' => array_merge(['folder' => $site->courseFolder], self::pageText($site->coursePage))];
        if ($site->headerImage !== null) {
            // each image's address in images/, where the way back finds it
            $sources = [];
            foreach ($site->headerImage->images as $image) {
                $sources[$image] = $this->copyImage($site->headerImage, $image);
            }
            $note['headerimage'] = array_merge(['images' => $sources], self::pageText($site->headerImage));
        }
        if ($site->courseFooter !== null && self::isGravCredit($site->courseFooter)) {
            $note['footer'] = self::pageText($site->courseFooter);
        }
        return $note;
    }

    // A page's front matter and text, with its spacing, as kept in a note
    private static function pageText(Page $page): array
    {
        return array_merge(['yaml' => $page->yaml, 'body' => trim($page->body)], self::spacing($page));
    }

    // The header image as a banner at the top of the home page, as Open Course Space shows it ([] when there's none)
    private function banner(?Page $headerImage): array
    {
        if ($headerImage === null || count($headerImage->images) === 0) {
            return [];
        }
        $images = $headerImage->images;
        sort($images);
        $this->bannerImage = $this->copyImage($headerImage, $images[0]);
        return ['![](' . self::imageAddress($this->bannerImage) . " ':class=banner-image')", ''];
    }

    // A stretch of the home page's own text (often just the blank lines between its parts), converted
    private function ownHomeText(array $lines): string
    {
        return Helpers::collapseBlankLines($this->convert(implode("\n", $lines), $this->course . '/home', 'home.md'));
    }

    // One part of the home page, with its Grav settings and the page-inject line it came from in hidden notes, and a
    // note where it ends (text after it is the home page's own)
    private function homePart(Page $part, string $injectLine): array
    {
        $body = trim($this->convert($this->withImagesFolder($part), $this->course . '/home', 'home.md'));
        $lines = ['', $this->note($part), Embeds::hiddenLine($injectLine), ''];
        if ($part->file === 'alert.md') {
            // an alert box in Grav: the Starter Kits' announcement box, in their card style (blank lines around the
            // text, so Docsify reads the Markdown inside it)
            $lines = array_merge($lines, Helpers::generated(['<blockquote class="announcement announcement-card">', '']), ['', $body, ''], Helpers::generated(['', '</blockquote>']));
        } else {
            $lines = array_merge($lines, [$body]);
        }
        return array_merge($lines, ['', '<!-- grav:/part -->', '']);
    }

    // A menu page (Schedule, Topics …): its text, with its title added when the text doesn't start with one
    private function writeMenuPage(Page $page): void
    {
        $file = $page->slug() . '.md';
        $body = trim($this->convert($this->withImagesFolder($page), $this->course . '/' . $page->slug(), $file));
        $lines = [$this->note($page), ''];
        if (!str_starts_with($body, '# ')) {
            $lines = array_merge($lines, Helpers::generated(['# ' . $page->title()]), ['']);
        }
        $lines[] = $body;
        $this->writeFile($file, implode("\n", $lines));
    }

    // The course sidebar, as in the Starter Kits: a section of links only (such as the LMS links) becomes a group in
    // _sidebar.md; the course details (instructor, office hours …) go on a Contact page. Where each group was, the
    // Contact page has a hidden note with the section's layout, so the way back puts it together again.
    // Returns the sidebar groups.
    private function writeContact(Page $sidebarPage): array
    {
        $text = trim($this->convert($this->withImagesFolder($sidebarPage), $this->course . '/sidebar', 'contact.md'));
        $groups = [];
        $contact = [];
        foreach (preg_split('/^(?=#{1,6}\s)/m', $text) as $section) {
            $lines = explode("\n", trim($section));
            $heading = '';
            if (preg_match('/^#{1,6}\s+(.+?)\s*$/', $lines[0], $found) === 1) {
                $heading = $found[1];
                array_shift($lines);
            }
            $links = [];
            $onlyLinks = true;
            foreach ($lines as $line) {
                if (trim($line) === '') {
                    continue;
                }
                // a link on its own line, maybe after an icon: [fa="calendar"][/fa][Calendar](…), which is by now
                // <!-- grav-embed: [fa="calendar"][/fa] -->:fas fa-calendar fa-fw:[Calendar](…)
                $pattern = '/^\s*[-*]?\s*((?:<!-- grav-embed: (\[fa[^\n]*?) -->:fa[srb] fa-[a-z0-9-]+ fa-fw:)?(\[(?:[^\[\]]|\[[^\]]*\])+\]\([^)]+\)))\s*$/';
                if (preg_match($pattern, $line, $found) === 1) {
                    $links[] = ['text' => $found[1], 'icon' => $found[2], 'link' => $found[3]];
                } else {
                    $onlyLinks = false;
                }
            }
            if ($heading !== '' && $onlyLinks && count($links) > 0) {
                $groups[] = '- **' . $heading . '**';
                foreach ($links as $link) {
                    $groups[] = '  - ' . self::withIconImage($link['link'], $link['icon']);
                }
                $contact[] = self::groupNote($section, $heading, $links);
                continue;
            }
            // only blank lines are trimmed, so a line break at a line's end ("  ") stays
            if (trim($section) !== '') {
                $contact[] = trim($section, "\n");
            }
        }
        $hasDetails = false;
        foreach ($contact as $section) {
            if (!str_starts_with($section, '<!-- grav:sidebar-group ')) {
                $hasDetails = true;
            }
        }
        if ($hasDetails) {
            $lines = array_merge([$this->note($sidebarPage), ''], Helpers::generated(['# Contact']), ['', implode("\n\n", $contact)]);
            $this->writeFile('contact.md', implode("\n", $lines));
        }
        return $groups;
    }

    // A sidebar section of links, as a hidden note: the section with its heading and links taken out, e.g.
    // "## {heading}\n{link}  \n{link}", so the way back can fill in the heading and links from _sidebar.md
    // (an icon stays in the layout as its shortcode: "[fa="calendar"][/fa]{link}")
    private static function groupNote(string $section, string $heading, array $links): string
    {
        // only blank lines are trimmed, so a line break at a line's end ("  ") stays
        $layout = trim($section, "\n");
        $headingAt = strpos($layout, $heading);
        $layout = substr($layout, 0, $headingAt) . '{heading}' . substr($layout, $headingAt + strlen($heading));
        foreach ($links as $link) {
            $at = strpos($layout, $link['text']);
            $layout = substr($layout, 0, $at) . $link['icon'] . '{link}' . substr($layout, $at + strlen($link['text']));
        }
        $json = json_encode(['layout' => $layout], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return '<!-- grav:sidebar-group ' . str_replace('-->', '-->', $json) . ' -->';
    }

    // A sidebar link with its icon in front, as the Starter Kits show them: an image from api.iconify.design. Its
    // Font Awesome 7 set is the one the theme uses, and it knows old and new names (check-circle and circle-check).
    // An old outline name drops its "-o" and uses the regular style: [fa="calendar-o"] → fa7-regular/calendar.svg.
    // Example: [Calendar](https://…) → [![Calendar Icon](https://api.iconify.design/fa7-solid/calendar.svg?height=16&color=%23808080)Calendar](https://…)
    private static function withIconImage(string $link, string $icon): string
    {
        if (preg_match('/^\[fa=?"?([a-z0-9-]+)/', $icon, $found) !== 1 || preg_match('/^\[(.*)\]\(/s', $link, $text) !== 1) {
            return $link;
        }
        $name = preg_replace('/^fa-/', '', $found[1]);
        $set = 'fa7-solid';
        if (str_ends_with($name, '-o')) {
            $set = 'fa7-regular';
            $name = substr($name, 0, -2);
        }
        $image = '![' . $text[1] . ' Icon](https://api.iconify.design/' . $set . '/' . $name . '.svg?height=16&color=%23808080)';
        return '[' . $image . substr($link, 1);
    }

    // The modules in order, then any link groups from the course sidebar. With a home page, the Modules page's own
    // settings are kept here (it has no Docsify page of its own).
    private function writeSidebar(Site $site, array $groups): void
    {
        $modulesPage = $site->modulesPage;
        $lines = [];
        if ($site->courseHome !== null) {
            $extra = [];
            if (trim($modulesPage->body) !== '') {
                $extra['body'] = trim($modulesPage->body);
            }
            $lines = [Helpers::gravNote($modulesPage, array_merge($extra, self::spacing($modulesPage))), ''];
        }
        if ($this->top !== '') {
            // in a site of several courses, the course's name first, in bold, as for guides, then a Home item for the
            // course's home page. Docsify attaches a page's headings to its own sidebar item and then forgets them; a
            // home page without an item kept its headings, which then showed under the next page opened
            $lines = array_merge($lines, Helpers::generated(['**' . $site->coursePage->title() . '**', '', '- [Home](home.md)']), ['']);
        }
        foreach ($modulesPage->children as $module) {
            // hidden or unpublished modules aren't listed
            if (Helpers::valueOr($module->meta, 'visible', true) === false || Helpers::valueOr($module->meta, 'published', true) === false) {
                continue;
            }
            if (count($module->children) === 0) {
                $lines[] = '- [' . $module->title() . '](' . $module->slug() . '.md)';
                continue;
            }
            // a module with pages inside it is a group: its own page first, then its pages, as in a guide's sidebar
            $lines[] = '- ' . $module->title();
            $lines[] = '  - [' . Helpers::overviewLabel($module->title(), true) . '](' . $module->slug() . '.md)';
            foreach ($module->children as $page) {
                if (Helpers::valueOr($page->meta, 'visible', true) !== false && Helpers::valueOr($page->meta, 'published', true) !== false) {
                    $lines[] = '  - [' . $page->title() . '](' . self::modulePageFile($module, $page) . ')';
                }
            }
        }
        $this->writeFile('_sidebar.md', implode("\n", array_merge($lines, $groups)));
    }

    // A page's hidden note, with the links converted since the last one (see Links::mapToDocsify) and the page's
    // spacing around its text when it isn't the usual one
    private function note(Page $page, array $extra = []): string
    {
        if (count($this->pageLinks) > 0) {
            $extra['links'] = $this->pageLinks;
        }
        $this->pageLinks = [];
        return Helpers::gravNote($page, array_merge($extra, self::spacing($page)));
    }

    // The blank space before and after a page's text, when it isn't a blank line before and a line end after
    private static function spacing(Page $page): array
    {
        $text = trim($page->body);
        $before = $page->body;
        $after = '';
        if ($text !== '') {
            $before = substr($page->body, 0, strpos($page->body, $text));
            $after = substr($page->body, strpos($page->body, $text) + strlen($text));
        }
        $spacing = [];
        if ($before !== "\n") {
            $spacing['before'] = $before;
        }
        if ($after !== "\n") {
            $spacing['after'] = $after;
        }
        return $spacing;
    }

    // The original site's address, kept with the home page (as for guides)
    private function siteNote(): array
    {
        if ($this->siteUrl === '') {
            return [];
        }
        return ['site' => $this->siteUrl];
    }

    // The header image Open Course Space shows for a module (header_image: true) or a week (unless header_image: false):
    // header_image_file, or the page's first image. Returns its address in images/, or '' when there isn't one.
    private function headerImage(Page $page): string
    {
        $isShown = !empty($page->meta['header_image']);
        // a week (item.md) shows its first image unless it's turned off
        if ($page->file === 'item.md') {
            $isShown = true;
            if (isset($page->meta['header_image']) && $page->meta['header_image'] === false) {
                $isShown = false;
            }
        }
        if (!$isShown || count($page->images) === 0) {
            return '';
        }
        $file = $page->setting('header_image_file');
        $images = $page->images;
        sort($images);
        if ($file === '' || !in_array(basename($file), $images, true)) {
            $file = $images[0];
        }
        return $this->copyImage($page, basename($file));
    }

    // The page's text with its own images pointing to images/ (the images are copied there)
    private function withImagesFolder(Page $page): string
    {
        $body = $page->body;
        foreach ($page->images as $image) {
            if (!str_contains($body, $image)) {
                continue;
            }
            $address = $this->copyImage($page, $image);
            // ![alt](image.jpg …) and image.jpg?options – only links to the file itself, not to other folders
            $body = preg_replace('/(!\[[^\]]*\]\()' . preg_quote($image, '/') . '(?=[)?\s])/', '$1' . $address, $body);
            // and an HTML image: <img src="image.jpg" width="28">
            $body = preg_replace('/(<img\b[^>]*?\ssrc=["\'])' . preg_quote($image, '/') . '(?=["\'?])/i', '$1' . $address, $body);
        }
        return $body;
    }

    // Copies a page's image into images/ (named after the page as well when another page has an image of the same
    // name) and returns its address there
    private function copyImage(Page $page, string $image): string
    {
        $source = $this->pagesDir . '/' . $page->folder . '/' . $image;
        $name = $image;
        if (isset($this->copiedImages[$name]) && $this->copiedImages[$name] !== $source) {
            $name = $page->slug() . '-' . $image;
        }
        if (!isset($this->copiedImages[$name])) {
            $target = $this->out . '/images/' . $name;
            if (!is_dir(dirname($target))) {
                mkdir(dirname($target), 0700, true);
            }
            copy($source, $target);
            $this->copiedImages[$name] = $source;
        }
        return 'images/' . $name;
    }

    // In a site of several courses, links to the course's pages start from the site's top, with a / for GitHub:
    // (module-01.md) → (/cpt363-basic/module-01.md). Images stay as they are.
    private function withTop(string $text): string
    {
        $files = array_unique(array_merge(array_values($this->addresses), ['contact.md']));
        return preg_replace_callback('/\]\(([A-Za-z0-9_-]+\.md)(?=[)?\s])/', function ($match) use ($files) {
            if (!in_array($match[1], $files, true)) {
                return $match[0];
            }
            return '](' . Helpers::fromFolder($this->top . $match[1], true);
        }, $text);
    }

    // A site of several courses: the Courses page as the site's home page – its text, then a card for each course
    // (its header image, name and description), as Open Course Space shows them. $courses: each course's Site, with
    // its header image's address in its folder (CourseDocsifyWriter::$bannerImage) as $courseBanners[folder].
    public static function writeCoursesPage(Page $page, array $courses, array $courseBanners, string $out, string $siteUrl = ''): void
    {
        $extra = [];
        if ($siteUrl !== '') {
            $extra['site'] = $siteUrl;
        }
        $title = $page->title();
        $lines = [Helpers::gravNote($page, array_merge($extra, self::spacing($page))), ''];
        $lines = array_merge($lines, Helpers::generated(['# ' . $title]), ['']);
        $codeParts = [];
        $text = Helpers::hideCode($page->body, $codeParts);
        $text = Embeds::toDocsify($text);
        $text = Callouts::toDocsify($text);
        $text = Links::newTabToDocsify($text);
        $lines[] = trim(Helpers::showCode($text, $codeParts));
        $lines[] = '';
        // portrait course images are shown whole, as Grav does (each is already copied into its course's folder)
        $bannerFiles = [];
        foreach ($courses as $course) {
            if (Helpers::valueOr($courseBanners, $course->courseFolder, '') !== '') {
                $bannerFiles[] = $out . '/' . Helpers::slugFromFolder($course->courseFolder) . '/' . $courseBanners[$course->courseFolder];
            }
        }
        $cards = ['<div class="card-list-courses' . Helpers::portraitCardsClass($bannerFiles) . '">', ''];
        foreach ($courses as $course) {
            $banner = '';
            if (isset($courseBanners[$course->courseFolder])) {
                $banner = $courseBanners[$course->courseFolder];
            }
            $cards = array_merge($cards, self::courseCard($course, $banner));
        }
        $cards[] = '</div>';
        $lines = array_merge($lines, Helpers::generated($cards), ['']);
        $lines = array_merge($lines, Helpers::generated(['<!-- Hides the sidebar on this page -->', DocsifyWriter::HIDE_SIDEBAR]));
        file_put_contents($out . '/home.md', implode("\n", $lines) . "\n");
        // a sidebar file with only a comment: Docsify looks for one beside the Courses page, and shows no sidebar
        file_put_contents($out . '/_sidebar.md', "<!-- No sidebar on the Courses page: each course folder has its own _sidebar.md -->\n");
        // an empty navbar (each course folder has its own _navbar.md): Docsify-This then leaves no room for one, as on
        // the Guides page (a comment here would count as content, and leave a gap above the page on phones)
        file_put_contents($out . '/_navbar.md', "\n");
    }

    // A course's card: its header image (already copied into the course's images/), name and description
    // An image's address for Markdown: spaces become %20 (an address can't have spaces). Example: images/Main%20Banner.jpg
    private static function imageAddress(string $path): string
    {
        return str_replace(' ', '%20', $path);
    }

    private static function courseCard(Site $course, string $banner): array
    {
        $slug = Helpers::slugFromFolder($course->courseFolder);
        $title = $course->coursePage->title();
        $image = '';
        if ($banner !== '') {
            $image = self::imageAddress($slug . '/' . $banner);
        }
        return Helpers::card($slug . '/home', $title, $image, $title, [$course->coursePage->setting('description')], '', true, false);
    }

    // Grav Markdown → Docsify Markdown, as for guides: embeds, callouts, links between the course's pages, then links
    // that only work on the Grav site
    private function convert(string $markdown, string $gravPath, string $where): string
    {
        $codeParts = [];
        $markdown = Helpers::hideCode($markdown, $codeParts);
        $markdown = Embeds::hideInjectLines($markdown, $codeParts, $this->siteUrl !== '');
        $markdown = Embeds::toDocsify($markdown);
        $markdown = Callouts::toDocsify($markdown);
        $markdown = Links::newTabToDocsify($markdown);
        $markdown = Links::imageSizeToDocsify($markdown);
        $markdown = Links::mapToDocsify($markdown, $this->addresses, $gravPath, $this->pageLinks);
        foreach (Callouts::unknownShortcodes($markdown) as $name) {
            $this->warnings[] = $where . ': the [' . $name . '] shortcode only works in Grav (left as it is)';
        }
        $markdown = Links::gravOnly($markdown, $gravPath, $this->siteUrl, $where, $this->warnings, $this->pageLinks);
        return Helpers::showCode($markdown, $codeParts);
    }

    private function writeFile(string $path, string $text): void
    {
        if ($this->top !== '') {
            $text = $this->withTop($text);
        }
        $target = $this->out . '/' . $path;
        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0700, true);
        }
        file_put_contents($target, rtrim($text) . "\n");
    }
}
