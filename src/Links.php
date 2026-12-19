<?php
namespace OPG;

// Links between guide pages. Grav: /guide/section/page (or /guide/section/page#heading).
// Docsify: guide/section/page.md (or guide/section/page.md?id=heading), read from the site's top folder.
class Links
{
    // ---- Grav → Docsify ----

    // $guideSlugs: every guide being written, so links between guides are converted too
    // $single: a single-guide site, whose sections are top-level folders and whose guide home is home.md
    // $inFolder: the page is in a folder, so its links start with /
    // $converted: each Docsify file a link now goes to is added, so gravOnly() leaves those links alone (from a page
    // in a folder they start with /, like the links that only work in Grav)
    public static function toDocsify(string $markdown, array $guideSlugs, bool $single, bool $inFolder = false, array &$converted = []): string
    {
        // ](/path) or ](/path#heading), maybe followed by a "title" or an option such as ':target=_blank'
        // (not //example.org, an address without https:)
        $pattern = '/\]\((\/(?!\/)[^)\s#?]*)(#[^)\s?]*)?( "[^"]*"| \'[^\']*\')?\)/';
        return preg_replace_callback($pattern, function ($match) use ($guideSlugs, $single, $inFolder, &$converted) {
            $anchor = '';
            if (isset($match[2])) {
                $anchor = $match[2];
            }
            $option = '';
            if (isset($match[3])) {
                $option = $match[3];
            }
            $docsifyPath = self::docsifyPath($match[1], $anchor, $guideSlugs, $single);
            if ($docsifyPath === '') {
                // not a guide page (the blog, an About page …): see gravOnly()
                return $match[0];
            }
            $address = Helpers::fromFolder($docsifyPath, $inFolder);
            $converted[] = strtok($address, '?');
            return '](' . $address . $option . ')';
        }, $markdown);
    }

    // Links to a page's Markdown version, a Grav feature
    // Example: 'See [this page](/guide/intro.md)' → ['/guide/intro.md']
    public static function markdownVersionLinks(string $markdown): array
    {
        preg_match_all('/\]\((\/(?!\/)[^)\s#?]*\.md)(#[^)\s?]*)?/', $markdown, $found);
        return array_values(array_unique($found[1]));
    }

    // '/guide/section/page' + '#heading' → 'guide/section/page.md?id=heading' ('' when it isn't a guide page)
    private static function docsifyPath(string $gravPath, string $anchor, array $guideSlugs, bool $single): string
    {
        $parts = self::pathParts($gravPath);
        if (count($parts) === 0 || !in_array($parts[0], $guideSlugs, true)) {
            return '';
        }
        // a page's Markdown version (/guide/page.md) is a Grav feature, not a guide page
        if (str_ends_with($gravPath, '.md')) {
            return '';
        }
        // Docsify jumps to a heading with ?id= instead of #
        $docsifyAnchor = '';
        if ($anchor !== '') {
            $docsifyAnchor = '?id=' . substr($anchor, 1);
        }

        if ($single) {
            // the guide's own address is the site's home page; its sections are top-level folders
            if (count($parts) === 1) {
                return 'home.md' . $docsifyAnchor;
            }
            array_shift($parts);
            if (count($parts) === 1) {
                return $parts[0] . '/README.md' . $docsifyAnchor;
            }
            return implode('/', $parts) . '.md' . $docsifyAnchor;
        }

        // a guide or a section is a folder with a README.md; a page is its own file
        if (count($parts) < 3) {
            return implode('/', $parts) . '/README.md' . $docsifyAnchor;
        }
        return implode('/', $parts) . '.md' . $docsifyAnchor;
    }

    // Links to pages listed in $map (a Grav address without its ending / => its Docsify file, e.g. '/modules/module-01'
    // => 'module-01.md'), as for a course, where module pages and menu pages all sit at the site's top
    // $pagePath: the page's own Grav address, which relative links (../modules/module-02) start from
    // $originals: each converted link as [its Docsify address, its Grav address as written], so the way back can give
    // the same Grav address again (../modules/module-02 and /modules/module-02 are the same Docsify address)
    public static function mapToDocsify(string $markdown, array $map, string $pagePath, ?array &$originals = null): string
    {
        // ](/modules/module-01) or ](../modules/module-02#heading "title")
        $pattern = '/\]\(((?:\/(?!\/)|\.\.?\/)[^)\s#?]*)(#[^)\s?]*)?( "[^"]*"| \'[^\']*\')?\)/';
        return preg_replace_callback($pattern, function ($match) use ($map, $pagePath, &$originals) {
            $url = $match[1];
            if (!str_starts_with($url, '/')) {
                $url = self::resolve($pagePath, $url);
            }
            $path = '/' . implode('/', self::pathParts($url));
            if (!isset($map[$path])) {
                // not a converted page (the blog, …): see gravOnly()
                return $match[0];
            }
            $anchor = '';
            if (isset($match[2]) && $match[2] !== '') {
                $anchor = '?id=' . substr($match[2], 1);
            }
            // kept only when written differently from the usual address (e.g. ../modules/module-02)
            $heading = Helpers::valueOr($match, 2, '');
            $written = $match[1] . $heading;
            $usualAddress = array_search($map[$path], $map, true) . $heading;
            if ($originals !== null && $written !== $usualAddress) {
                $originals[] = [$map[$path] . $anchor, $written];
            }
            $title = Helpers::valueOr($match, 3, '');
            return '](' . $map[$path] . $anchor . $title . ')';
        }, $markdown);
    }

    // The way back for a course: links to its Docsify pages (module-01.md, module-01.md?id=heading, or module-01
    // without .md) → their Grav address. $originals (from mapToDocsify) gives a link its Grav address as it was
    // written, as long as it still goes to the same page; other links get the page's address from $addresses
    // (Docsify file => Grav address).
    public static function mapToGrav(string $markdown, array $addresses, array $originals = []): string
    {
        // ](page) or ](page.md?id=heading), maybe with a "title" or ':option'
        $pattern = '/\]\(((?:\.\/)?[A-Za-z0-9_\/-]+(?:\.[A-Za-z0-9_-]+)*?)(\.md)?(\?id=[^)\s]*)?( "[^"]*"| \'[^\']*\')?\)/';
        return preg_replace_callback($pattern, function ($match) use ($addresses, &$originals) {
            // a link may start with ./ or, from a page in a folder, with /
            $file = ltrim(preg_replace('/^\.\//', '', $match[1]), '/') . '.md';
            if (!isset($addresses[$file])) {
                return $match[0];
            }
            $docsifyAddress = $file . Helpers::valueOr($match, 3, '');
            $option = Helpers::valueOr($match, 4, '');
            foreach ($originals as $index => $original) {
                if ($original[0] === $docsifyAddress) {
                    unset($originals[$index]);
                    return '](' . $original[1] . $option . ')';
                }
            }
            $anchor = '';
            if (isset($match[3]) && $match[3] !== '') {
                $anchor = '#' . substr($match[3], strlen('?id='));
            }
            return '](' . $addresses[$file] . $anchor . $option . ')';
        }, $markdown);
    }

    // A button to one of the site's own pages, as Embeds::toGrav makes it from Docsify's [label](page ':class=button'):
    // its address becomes the page's Grav address, as mapToGrav does for links.
    // Example: [button label="View Week 1" url="module-01" /] → [button label="View Week 1" url="/my-course/modules/module-01" /]
    public static function buttonsToGrav(string $markdown, array $addresses): string
    {
        $pattern = '/(\[button label="[^"]*"(?: classes="[^"]*")? url=")((?:\.\/)?[A-Za-z0-9_\/-]+?)(\.md)?(\?id=[^"]*)?(" \/\])/';
        return preg_replace_callback($pattern, function ($match) use ($addresses) {
            $file = ltrim(preg_replace('/^\.\//', '', $match[2]), '/') . '.md';
            if (!isset($addresses[$file])) {
                return $match[0];
            }
            $anchor = '';
            if (isset($match[4]) && $match[4] !== '') {
                $anchor = '#' . substr($match[4], strlen('?id='));
            }
            return $match[1] . $addresses[$file] . $anchor . $match[5];
        }, $markdown);
    }

    // Links that only work on the Grav site: pages that aren't guides (About, the blog), Grav views such as
    // ?embedded=true, and relative links such as ../readme. With the original site's address they become full
    // links to it; without one they're left as they are and listed in $warnings.
    // $pagePath: the page's own address on the Grav site, e.g. /open-education-essentials (relative links start there)
    // $originals: when given, each relative link made full is added as [full link, relative link], so it can go back
    // $converted: Docsify files that links already go to (see toDocsify), which are left as they are
    public static function gravOnly(string $markdown, string $pagePath, string $siteUrl, string $where, array &$warnings, ?array &$originals = null, array $converted = []): string
    {
        $siteUrl = rtrim($siteUrl, '/');
        // [text](/path…), [text](../path…) and [text](./path…), images included, maybe followed by a "title" or an
        // option such as ':target=_blank' (not //example.org, an address without https:)
        $pattern = '/(!?)\[([^\]]*)\]\(((?:\/(?!\/)|\.\.?\/)[^)\s]*)( "[^"]*"| \'[^\']*\')?\)/';
        return preg_replace_callback($pattern, function ($match) use ($pagePath, $siteUrl, $where, &$warnings, &$originals, $converted) {
            // a link that already goes to a converted Docsify page (with or without ?id=…) works as it is
            if (in_array(strtok($match[3], '?'), $converted, true)) {
                return $match[0];
            }
            $url = $match[3];
            $option = '';
            if (isset($match[4])) {
                $option = $match[4];
            }
            if (!str_starts_with($url, '/')) {
                $url = self::resolve($pagePath, $url);
            }
            if ($siteUrl === '') {
                $warnings[] = $where . ': "' . $match[3] . '" only works on the Grav site (add the original site address to link to it there)';
                return $match[0];
            }
            if ($originals !== null && !str_starts_with($match[3], '/')) {
                $originals[] = [$siteUrl . $url, $match[3]];
            }
            return $match[1] . '[' . $match[2] . '](' . $siteUrl . $url . $option . ')';
        }, $markdown);
    }

    // As Grav reads a relative link, from the page itself: ../readme from /open-education-essentials → /readme, and
    // ../../syllabus from /cpt363-basic/modules/welcome → /cpt363-basic/syllabus
    private static function resolve(string $pagePath, string $relative): string
    {
        $parts = self::pathParts($pagePath);
        foreach (explode('/', $relative) as $piece) {
            if ($piece === '..') {
                array_pop($parts);
            } elseif ($piece !== '.' && $piece !== '') {
                $parts[] = $piece;
            }
        }
        return '/' . implode('/', $parts);
    }

    // '/guide/section/' → ['guide', 'section']
    private static function pathParts(string $path): array
    {
        $parts = [];
        foreach (explode('/', $path) as $piece) {
            if ($piece !== '') {
                $parts[] = $piece;
            }
        }
        return $parts;
    }

    // ---- Docsify → Grav ----

    // guide/section/page.md?id=heading → /guide/section/page#heading, guide/README.md → /guide,
    // home.md → / (or, in a single guide, the guide's address). Links to the original site go back to Grav's own
    // form (/about). $singleGuide: the single guide's address name, or '' for a site with a Guides page.
    // $keepSiteLinks: in a site this converter made, a link starting with / may be one it kept for the Grav site
    // (such as /guide/page.md, a page's Markdown version), left as it is.
    // $keptLinks: the page's noted kept links (see DocsifyWriter::withKeptLinks); null for a site made before them,
    // where every / link was a kept one
    public static function toGrav(string $markdown, string $singleGuide, string $siteUrl, bool $keepSiteLinks = false, ?array $keptLinks = null): string
    {
        // ](some/file.md) or ](some/file.md?id=heading) – a relative link to a Docsify page – maybe followed by a
        // "title" or an option such as ':target=_blank' (see newTabToGrav)
        $pattern = '/\]\(([A-Za-z0-9._\/-]+\.md)(\?id=[^)\s]*)?( "[^"]*"| \'[^\']*\')?\)/';
        $markdown = preg_replace_callback($pattern, function ($match) use ($singleGuide, $keepSiteLinks, $keptLinks) {
            if ($keepSiteLinks && str_starts_with($match[1], '/')) {
                $isKept = $keptLinks === null || in_array($match[1], $keptLinks, true);
                if ($isKept) {
                    return $match[0];
                }
            }
            $anchor = '';
            if (isset($match[2]) && $match[2] !== '') {
                $anchor = '#' . substr($match[2], strlen('?id='));
            }
            $option = '';
            if (isset($match[3])) {
                $option = $match[3];
            }
            return '](' . self::gravPath($match[1], $singleGuide) . $anchor . $option . ')';
        }, $markdown);

        if ($siteUrl !== '') {
            $markdown = str_replace('](' . rtrim($siteUrl, '/') . '/', '](/', $markdown);
        }
        return $markdown;
    }

    // 'guide/section/page.md' → '/guide/section/page', 'guide/README.md' → '/guide', 'home.md' → '/'
    private static function gravPath(string $docsifyPath, string $singleGuide): string
    {
        // a link from the site's top (/topic-one.md) is the same page as topic-one.md
        $parts = explode('/', ltrim($docsifyPath, '/'));
        $fileName = array_pop($parts);
        if ($fileName !== 'README.md' && $fileName !== 'home.md') {
            $parts[] = substr($fileName, 0, -strlen('.md'));
        }

        if ($fileName === 'home.md' && count($parts) === 0) {
            if ($singleGuide !== '') {
                return '/' . $singleGuide;
            }
            return '/';
        }
        if ($singleGuide !== '') {
            array_unshift($parts, $singleGuide);
        }
        return '/' . implode('/', $parts);
    }

    // ---- opening links in a new tab ----

    // Grav: [text](https://example.org/?target=_blank#part) → Docsify: [text](https://example.org/#part ':target=_blank'),
    // and an address with its own settings: [text](https://example.org/?a=1&target=_blank#part)
    public static function newTabToDocsify(string $markdown): string
    {
        return preg_replace('/\]\(([^)\s]+?)[?&]target=_blank(#[^)\s]*)?\)/', '](\1\2 \':target=_blank\')', $markdown);
    }

    // Docsify: [text](https://example.org/#part ':target=_blank') → Grav: [text](https://example.org/?target=_blank#part),
    // joined with & to an address that has its own settings (such as a Docsify-This link), so they stay as they are
    public static function newTabToGrav(string $markdown): string
    {
        // the link's address, and any #part of it, then the option in single or double quotes
        return preg_replace_callback('/\]\(([^)\s#]+)(#[^)\s]*)? [\'"]:target=_blank[\'"]\)/', function ($match) {
            $joiner = strpos($match[1], '?') === false ? '?' : '&';
            $part = isset($match[2]) ? $match[2] : '';
            return '](' . $match[1] . $joiner . 'target=_blank' . $part . ')';
        }, $markdown);
    }

    // Docsify's image and link options → Grav's: ![alt](photo.jpg ':no-zoom :class=wide') → ![alt](photo.jpg?classes=wide),
    // [Quiz](https://example.org ':class=button') → [Quiz](https://example.org?classes=button).
    // The kits' banner images become an image Grav crops to a wide strip, which works in any theme:
    // ![alt](photo.jpg ':class=banner-image') → ![alt](photo.jpg?cropZoom=1200,300). Grav has nothing like :no-zoom,
    // so it's dropped. An image's size becomes a style, which wins over a theme's own image width:
    // ![alt](photo.jpg ':size=50%') → ![alt](photo.jpg?style=width:50%), ':size=300x200' → ?style=width:300px;height:200px.
    // A banner already fills the width, so a banner's size is dropped (and it comes back to Docsify as a banner).
    public static function imageOptionsToGrav(string $markdown): string
    {
        $pattern = '/(!?\[[^\]]*\]\()([^)\s]+) ([\'"])([^\'")]*:(?:no-zoom|class=|size=)[^\'")]*)\3\)/';
        return preg_replace_callback($pattern, function ($match) {
            $isImage = str_starts_with($match[1], '!');
            $classes = [];
            $options = [];
            $sizeStyle = '';
            $isBanner = false;
            foreach (preg_split('/\s+/', trim($match[4])) as $option) {
                // an image's size: a width (300 or 50%), or a width and height (300x200)
                if ($isImage && preg_match('/^:size=([0-9]+%?)(?:x([0-9]+%?))?$/', $option, $size) === 1) {
                    $sizeStyle = 'width:' . self::cssLength($size[1]);
                    if (isset($size[2])) {
                        $sizeStyle .= ';height:' . self::cssLength($size[2]);
                    }
                    continue;
                }
                if (!str_starts_with($option, ':class=')) {
                    continue;
                }
                $class = substr($option, strlen(':class='));
                if ($isImage && isset(self::BANNER_CROPS[$class])) {
                    $options[] = 'cropZoom=' . self::BANNER_CROPS[$class];
                    $isBanner = true;
                } else {
                    $classes[] = $class;
                }
            }
            // the image's size, unless it's a banner
            if ($sizeStyle !== '' && !$isBanner) {
                $options[] = 'style=' . $sizeStyle;
            }
            // several classes go in one classes= (Grav reads only one)
            if (count($classes) > 0) {
                $options[] = 'classes=' . implode(',', $classes);
            }
            $source = $match[2];
            foreach ($options as $option) {
                // add to the address's ?query if it already has one
                $separator = '?';
                if (str_contains($source, '?')) {
                    $separator = '&';
                }
                $source .= $separator . $option;
            }
            return $match[1] . $source . ')';
        }, $markdown);
    }

    // Grav's image style → Docsify's size, the way back from imageOptionsToGrav:
    // ![alt](photo.jpg?style=width:50%) → ![alt](photo.jpg ":size=50%"),
    // ?style=width:300px;height:200px → ":size=300x200"
    public static function imageSizeToDocsify(string $markdown): string
    {
        $pattern = '/(!\[[^\]]*\]\()([^)\s?]+)\?style=width:([0-9]+(?:%|px));?(?:height:([0-9]+(?:%|px));?)?\)/';
        return preg_replace_callback($pattern, function ($match) {
            // Docsify's size has no px: 300px is 300
            $size = str_replace('px', '', $match[3]);
            if (isset($match[4]) && $match[4] !== '') {
                $size .= 'x' . str_replace('px', '', $match[4]);
            }
            return $match[1] . $match[2] . ' ":size=' . $size . '")';
        }, $markdown);
    }

    // A Docsify size (300 or 50%) as a CSS length (300px or 50%)
    private static function cssLength(string $size): string
    {
        if (str_ends_with($size, '%')) {
            return $size;
        }
        return $size . 'px';
    }

    // the kits' banner image classes, and the width and height Grav crops them to (about the kits' banner shapes)
    public const BANNER_CROPS = ['banner-image' => '1200,300', 'banner-tall-image' => '1200,420'];
}
