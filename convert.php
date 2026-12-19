<?php
// Converts guides and courses and sends back a zip: a Docsify site (in a GitHub or Codeberg repo, or an uploaded zip)
// becomes Grav pages, and an uploaded zip of Grav pages becomes Docsify pages.
// Errors come back as plain text (with an error status), which the upload page shows.
require_once __DIR__ . '/vendor/autoload.php';

use OPG\CourseDocsifyReader;
use OPG\CourseDocsifyWriter;
use OPG\CourseGravReader;
use OPG\CourseGravWriter;
use OPG\CourseSite;
use OPG\DocsifyReader;
use OPG\DocsifyWriter;
use OPG\GravReader;
use OPG\GravWriter;
use OPG\Helpers;
use OPG\Preview;
use OPG\Site;

set_time_limit(300);
ini_set('memory_limit', '512M');

// true when the page asks for a preview (sample pages as JSON) instead of the zip
$previewMode = isset($_POST['preview']) && $_POST['preview'] !== '';

// Sends an error message back to the page and stops (as JSON for a preview)
function fail(string $message): void
{
    global $previewMode;
    http_response_code(400);
    // the message is only ever shown as text
    header('X-Content-Type-Options: nosniff');
    if ($previewMode) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => $message]);
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo $message;
    }
    exit;
}

function removeFolder(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    // CHILD_FIRST lists a folder's contents before the folder itself, so each folder is empty when removed
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        if ($item->isDir()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }
    rmdir($dir);
}

// Unzips only what the converter needs (Markdown pages and images), skipping any path that tries to leave the folder
function unzipPages(string $zipFile, string $into): void
{
    $zip = new ZipArchive();
    if ($zip->open($zipFile) !== true) {
        fail('That file isn\'t a zip file. Zip your site\'s pages folder and upload the zip.');
    }
    // a small zip can unpack to a huge size (a "zip bomb"), so the number of files and their unzipped size are capped
    if ($zip->numFiles > 20000) {
        fail('That zip has too many files (more than 20,000).');
    }
    $unzippedSize = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = $zip->statIndex($i);
        $unzippedSize += $entry['size'];
    }
    if ($unzippedSize > 500 * 1024 * 1024) {
        fail('That zip unpacks to more than 500 MB.');
    }
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        $isFolder = str_ends_with($name, '/');
        $isUnsafe = str_contains($name, '..') || str_starts_with($name, '/');
        $isMacExtra = str_contains($name, '__MACOSX');
        // Markdown pages, their images, a Starter Kit's index.html (only read for the site's name) and a Docsify
        // site's custom.css (only read for its colour)
        $isNeeded = str_ends_with(strtolower($name), '.md') || Helpers::isImage($name) || basename($name) === 'index.html';
        if (basename($name) === 'custom.css') {
            $isNeeded = true;
        }
        if ($isFolder || $isUnsafe || $isMacExtra || !$isNeeded) {
            continue;
        }
        $target = $into . '/' . $name;
        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0700, true);
        }
        file_put_contents($target, $zip->getFromIndex($i));
    }
    $zip->close();
}

// The pages folder is the one whose sub-folders hold the guides (a section-list.md or guide.md in each), wherever
// it sits in the zip: user/pages, pages, or the zip's top level. Returns '' when there are no guides.
function findPagesFolder(string $dir): string
{
    $pagesFolder = '';
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (!in_array($file->getFilename(), ['section-list.md', 'guide.md'], true)) {
            continue;
        }
        // the guide's home page is in the guide's folder, which is in the pages folder
        $candidate = dirname($file->getPath());
        if ($pagesFolder === '' || strlen($candidate) < strlen($pagesFolder)) {
            $pagesFolder = $candidate;
        }
    }
    return $pagesFolder;
}

// A course's folder is the one with its settings (course.md) in it, wherever it sits in the zip – an Open Course Space
// course's own folder. Returns '' when there isn't one.
function findCourseFolder(string $dir): string
{
    $courseFolder = '';
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getFilename() !== 'course.md') {
            continue;
        }
        $candidate = $file->getPath();
        if ($courseFolder === '' || strlen($candidate) < strlen($courseFolder)) {
            $courseFolder = $candidate;
        }
    }
    return $courseFolder;
}

// How many files called $name there are in $dir and its folders
function countFiles(string $dir, string $name): int
{
    $count = 0;
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getFilename() === $name) {
            $count++;
        }
    }
    return $count;
}

// A Docsify course (one course, laid out like the Docsify Open Course Starter Kit): its own sidebar lists module,
// week or workshop session pages (module-01.md, week-1, session-01), or its pages were converted from Open Course Space (with their notes, or
// without them: its Modules page, modules.md)
function isDocsifyCourse(string $docsifyFolder): bool
{
    if (is_file($docsifyFolder . '/modules.md')) {
        return true;
    }
    $sidebar = $docsifyFolder . '/_sidebar.md';
    if (is_file($sidebar) && preg_match_all('/\]\((?:\.\/)?(?:module|week|session)-?[0-9]+(?:\.md)?\)/i', (string)file_get_contents($sidebar)) >= 2) {
        return true;
    }
    foreach (glob($docsifyFolder . '/*.md') as $path) {
        if (str_contains((string)file_get_contents($path, false, null, 0, 300), 'course-page.md"')) {
            return true;
        }
    }
    return false;
}

// Any course site: Grav course pages (a Modules page, module.md), or a Docsify course – a sidebar listing module or
// week pages (module-01.md, week-1), or pages converted from a course. Used to tell a MultiCourse site (courses in
// folders) from a guide site.
function isCourseSite(string $dir): bool
{
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $name = $file->getFilename();
        if ($name === 'module.md') {
            return true;
        }
        if ($name === '_sidebar.md') {
            // links such as (module-01.md), (./week-1) or (cpt363-1/module-01) – a folder before the name is fine
            $moduleLinks = preg_match_all('/\]\((?:[^)\s\/]+\/)*(?:module|week|session)-?[0-9]+(?:\.md)?\)/i', (string)file_get_contents($file->getPathname()));
            if ($moduleLinks >= 2) {
                return true;
            }
        }
        if (str_ends_with($name, '.md') && str_contains((string)file_get_contents($file->getPathname(), false, null, 0, 300), 'course-page.md"')) {
            return true;
        }
    }
    return false;
}

// A Docsify guide site's folder is the one with home.md (and _sidebar.md files), wherever it sits in the zip:
// the top, a repo folder, or a Starter Kit's docs/ folder. Returns '' when there isn't one.
function findDocsifyFolder(string $dir): string
{
    $docsifyFolder = '';
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getFilename() !== 'home.md') {
            continue;
        }
        $candidate = $file->getPath();
        if ($docsifyFolder === '' || strlen($candidate) < strlen($docsifyFolder)) {
            $docsifyFolder = $candidate;
        }
    }
    return $docsifyFolder;
}

// A Docsify site's link colour, for the notes: from its custom.css (a Starter Kit's, or one Docsify-This loads),
// else from link-color= in the Docsify-This link in its README, else the default blue of Docsify-This and the kits
function findDocsifyColour(string $docsifyFolder): string
{
    foreach ([$docsifyFolder . '/assets/css/custom.css', $docsifyFolder . '/custom.css'] as $cssFile) {
        if (!is_file($cssFile)) {
            continue;
        }
        // leave out commented-out colours, such as a kit's sample colour schemes
        $css = preg_replace('#/\*.*?\*/#s', '', file_get_contents($cssFile));
        if (preg_match('/--link-color:\s*(#[0-9a-fA-F]{6})/', $css, $match)) {
            return $match[1];
        }
    }
    // a Docsify-This site's README is beside its pages; a Starter Kit's is one folder up from docs/
    foreach ([$docsifyFolder . '/README.md', dirname($docsifyFolder) . '/README.md'] as $readme) {
        if (is_file($readme) && preg_match('/[?&]link-color=([0-9a-fA-F]{6})/', file_get_contents($readme), $match)) {
            return '#' . $match[1];
        }
    }
    return '#0374B5';
}

// Whether any moved page links to its own repo's pages through Docsify-This (such as a workshop's "Present this
// session" links) – a basePath with the repo's owner/name, or the YOUR-NAME/YOUR-REPO placeholders
function hasOwnDocsifyThisLinks(string $dir, ?array $repo): bool
{
    // an uploaded zip has no repo address, so only the placeholders are looked for
    $ownRepo = 'YOUR-NAME/YOUR-REPO';
    if ($repo !== null) {
        $ownRepo = preg_quote($repo['owner'] . '/' . $repo['repo'], '#') . '|YOUR-NAME/YOUR-REPO';
    }
    $pattern = '#docsify-this\.net/\?basePath=[^\s)"&]*/(' . $ownRepo . ')([/&\s)"]|$)#i';
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() === 'md' && preg_match($pattern, file_get_contents($file->getPathname())) === 1) {
            return true;
        }
    }
    return false;
}

// Saves bridge-notes.txt: what was moved, anything to check, and any tips. $courses: the courses converted,
// listed instead of guides – a course's modules, or each course of several
function writeNotes(string $file, array $guides, array $warnings, array $tips = [], array $courses = [], array $publishSteps = []): void
{
    $notes = ['Grav Docsify Bridge – notes', ''];
    // for a Docsify download, how to publish it comes first
    foreach ($publishSteps as $line) {
        $notes[] = $line;
    }
    if (count($publishSteps) > 0) {
        $notes[] = '';
    }
    if (count($courses) === 1) {
        $course = $courses[0];
        $notes[] = 'Course moved: ' . count($course->modulesPage->children) . ' modules and ' . count($course->coursePages) . ' menu pages';
        foreach ($course->modulesPage->children as $module) {
            $notes[] = '- ' . $module->title();
        }
    } elseif (count($courses) > 1) {
        $notes[] = 'Courses moved: ' . count($courses);
        foreach ($courses as $course) {
            $notes[] = '- ' . $course->coursePage->title() . ' (' . count($course->modulesPage->children) . ' modules, ' . count($course->coursePages) . ' menu pages)';
        }
    } else {
        $notes[] = 'Guides moved: ' . count($guides);
    }
    foreach ($guides as $guide) {
        $pageCount = 0;
        foreach ($guide->children as $section) {
            $pageCount += 1 + count($section->children);
        }
        $notes[] = '- ' . $guide->title() . ' (' . count($guide->children) . ' sections, ' . $pageCount . ' pages)';
    }
    $notes[] = '';
    if (count($warnings) > 0) {
        $notes[] = 'To check:';
        foreach ($warnings as $warning) {
            $notes[] = '- ' . $warning;
        }
    } else {
        $notes[] = 'Nothing to check.';
    }
    foreach ($tips as $tip) {
        $notes[] = '';
        $notes[] = 'Tip: ' . $tip;
    }
    file_put_contents($file, implode("\n", $notes) . "\n");
}

// For a Docsify download: how to publish it on GitHub or Codeberg, with its Docsify-This link (the same settings
// as the example sites on the converters' pages). $siteName: shown at the top of the site.
function publishSteps(string $outDir, string $siteName): array
{
    $link = 'https://docsify-this.net/?basePath=https://raw.githubusercontent.com/YOUR-NAME/YOUR-REPO/main'
        . '&homepage=home.md&sidebar=true&loadSidebar=_sidebar.md&loadNavbar=_navbar.md';
    if (is_file($outDir . '/_footer.md')) {
        $link .= '&loadFooter=_footer.md';
    }
    $link .= '&pagination=true&searchbox=true&collapsibleSidebarGroups=true&dark-mode=auto'
        . '&name=' . rawurlencode($siteName) . '&zoom-images=true';

    $steps = [
        'Publish it with Docsify-This',
        '1. Create a new public repository on GitHub (https://github.com/new) or Codeberg (https://codeberg.org/repo/create).',
        '   New to them? Signing up is free.',
        '2. Unzip this download and upload everything inside it – its files and folders, not the folder itself.',
    ];
    // GitHub's upload page takes up to 100 files at a time
    if (countAllFiles($outDir) > 100) {
        $steps[] = '   It has more than 100 files, the most GitHub takes at a time, so upload it in parts – a few folders at a time.';
    }
    $replace = 'your user name for YOUR-NAME and the repository\'s name for YOUR-REPO';
    if ($siteName === 'Your Site Name') {
        $replace = 'your user name for YOUR-NAME, the repository\'s name for YOUR-REPO and your site\'s name for Your%20Site%20Name';
    }
    $steps[] = '3. Open your site with this Docsify-This link, with ' . $replace . ':';
    $steps[] = '   ' . $link;
    $steps[] = '   On Codeberg, change the basePath to https://raw.codeberg.page/YOUR-NAME/YOUR-REPO';
    $steps[] = 'Or, for a site with its own web address, put the files in a Docsify Starter Kit\'s docs/ folder.';
    return $steps;
}

// Counts every file in a folder and its subfolders
function countAllFiles(string $dir): int
{
    $count = 0;
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $count++;
    }
    return $count;
}

function zipFolder(string $dir, string $zipFile): void
{
    $zip = new ZipArchive();
    $zip->open($zipFile, ZipArchive::CREATE);
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $nameInZip = substr($file->getPathname(), strlen($dir) + 1);
        $zip->addFile($file->getPathname(), $nameInZip);
    }
    $zip->close();
}

// Reads a GitHub or Codeberg repo address into its parts, or returns null when it isn't one. Accepts
//   https://github.com/owner/repo                             (the repo's default branch)
//   https://github.com/owner/repo/tree/main/docs              (a branch, and a folder in it)
//   https://raw.githubusercontent.com/owner/repo/main/docs
//   https://codeberg.org/owner/repo                           (the repo's default branch)
//   https://codeberg.org/owner/repo/src/branch/main/docs      (a branch, and a folder in it)
//   https://raw.codeberg.page/owner/repo/docs                 (or .../owner/repo/@main/docs)
//   a docsify-this.net link, whose basePath is one of the addresses above
// Example: https://codeberg.org/me/guides → ['host' => 'codeberg', 'owner' => 'me', 'repo' => 'guides', 'branch' => '', 'folder' => '']
function parseRepoAddress(string $address): ?array
{
    $address = trim($address);
    // a docsify-this.net link: the repo is in its basePath
    $query = parse_url($address, PHP_URL_QUERY);
    if (is_string($query) && str_contains($address, 'docsify-this')) {
        parse_str($query, $parameters);
        if (isset($parameters['basePath']) && is_string($parameters['basePath'])) {
            $address = $parameters['basePath'];
        }
    }

    // owner, repo and branch names only use letters, numbers, - _ and .
    $name = '[A-Za-z0-9_.-]+';

    // GitHub
    if (preg_match('#^https?://github\.com/(' . $name . ')/(' . $name . ')(?:/tree/(' . $name . ')(/[^?\#]*)?)?/?$#', $address, $found) === 1) {
        $branch = Helpers::valueOr($found, 3, '');
        $folder = Helpers::valueOr($found, 4, '');
        return ['host' => 'github', 'owner' => $found[1], 'repo' => preg_replace('/\.git$/', '', $found[2]), 'branch' => $branch, 'folder' => trim($folder, '/')];
    }
    if (preg_match('#^https?://raw\.githubusercontent\.com/(' . $name . ')/(' . $name . ')/(' . $name . ')(/[^?\#]*)?/?$#', $address, $found) === 1) {
        $folder = Helpers::valueOr($found, 4, '');
        return ['host' => 'github', 'owner' => $found[1], 'repo' => $found[2], 'branch' => $found[3], 'folder' => trim($folder, '/')];
    }

    // Codeberg
    if (preg_match('#^https?://codeberg\.org/(' . $name . ')/(' . $name . ')(?:/src/branch/(' . $name . ')(/[^?\#]*)?)?/?$#', $address, $found) === 1) {
        $branch = Helpers::valueOr($found, 3, '');
        $folder = Helpers::valueOr($found, 4, '');
        return ['host' => 'codeberg', 'owner' => $found[1], 'repo' => preg_replace('/\.git$/', '', $found[2]), 'branch' => $branch, 'folder' => trim($folder, '/')];
    }
    // raw.codeberg.page: an optional @branch comes right after the repo, otherwise it's the default branch
    if (preg_match('#^https?://raw\.codeberg\.page/(' . $name . ')/(' . $name . ')(?:/@(' . $name . '))?(/[^?\#]*)?/?$#', $address, $found) === 1) {
        $branch = Helpers::valueOr($found, 3, '');
        $folder = Helpers::valueOr($found, 4, '');
        return ['host' => 'codeberg', 'owner' => $found[1], 'repo' => $found[2], 'branch' => $branch, 'folder' => trim($folder, '/')];
    }
    return null;
}

// Downloads a GitHub or Codeberg repo as a zip (only ever from github.com or codeberg.org, at an address built
// here, never one sent in)
function downloadRepoZip(array $repo, string $target): void
{
    $hostName = 'GitHub';
    if ($repo['host'] === 'codeberg') {
        $hostName = 'Codeberg';
    }
    if (!function_exists('curl_init')) {
        fail('This server can\'t download from ' . $hostName . '. Download the repo as a zip on ' . $hostName . ' and upload that instead.');
    }
    // HEAD is the repo's default branch (on both GitHub and Codeberg)
    $branch = $repo['branch'];
    if ($branch === '') {
        $branch = 'HEAD';
    }
    $site = 'https://github.com/';
    if ($repo['host'] === 'codeberg') {
        $site = 'https://codeberg.org/';
    }
    $url = $site . rawurlencode($repo['owner']) . '/' . rawurlencode($repo['repo']) . '/archive/' . rawurlencode($branch) . '.zip';

    $file = fopen($target, 'w');
    $download = curl_init($url);
    curl_setopt($download, CURLOPT_FILE, $file);
    // GitHub sends the zip from codeload.github.com, so its redirect is followed (HTTPS only)
    curl_setopt($download, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($download, CURLOPT_MAXREDIRS, 3);
    curl_setopt($download, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
    curl_setopt($download, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
    curl_setopt($download, CURLOPT_TIMEOUT, 120);
    curl_setopt($download, CURLOPT_USERAGENT, 'Grav Docsify Bridge');
    // stop a download that grows past the 200 MB limit
    curl_setopt($download, CURLOPT_NOPROGRESS, false);
    curl_setopt($download, CURLOPT_PROGRESSFUNCTION, 'stopLargeDownloads');
    $finished = curl_exec($download);
    $status = curl_getinfo($download, CURLINFO_RESPONSE_CODE);
    fclose($file);

    if ($finished === false && filesize($target) > 200 * 1024 * 1024) {
        fail('That repo is larger than the 200 MB limit.');
    }
    if ($finished === false || $status !== 200) {
        fail('That repo couldn\'t be downloaded from ' . $hostName . '. Check the address, and that the repo is public – or try again in a moment, as ' . $hostName . ' sometimes doesn\'t answer.');
    }
}

// Called by curl while downloading: returning anything but 0 stops the download
function stopLargeDownloads($download, $downloadTotal, $downloaded, $uploadTotal, $uploaded): int
{
    if ($downloaded > 200 * 1024 * 1024) {
        return 1;
    }
    return 0;
}

// ---- the upload ----

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.html');
    exit;
}

// When the upload is larger than post_max_size, PHP empties $_FILES and $_POST entirely (a repo address alone
// sends no file, but its $_POST isn't empty)
$uploadSize = 0;
if (isset($_SERVER['CONTENT_LENGTH'])) {
    $uploadSize = (int)$_SERVER['CONTENT_LENGTH'];
}
if (count($_FILES) === 0 && count($_POST) === 0 && $uploadSize > 0) {
    fail('The server rejected the upload – the file is probably larger than its limit (' . ini_get('post_max_size') . ').');
}
// either a zip file or a GitHub or Codeberg repo address
$repoAddress = '';
if (isset($_POST['repo'])) {
    $repoAddress = trim((string)$_POST['repo']);
}
$hasFile = isset($_FILES['site']) && $_FILES['site']['error'] !== UPLOAD_ERR_NO_FILE;
$repo = null;
if (!$hasFile) {
    if ($repoAddress === '') {
        fail('Choose a zip file, or enter a GitHub or Codeberg repo address.');
    }
    $repo = parseRepoAddress($repoAddress);
    if ($repo === null) {
        fail('That isn\'t a GitHub or Codeberg repo address. It should look like https://github.com/your-name/your-repo or https://codeberg.org/your-name/your-repo');
    }
} else {
    $upload = $_FILES['site'];
    if ($upload['error'] !== UPLOAD_ERR_OK) {
        fail('The upload didn\'t finish (error code ' . $upload['error'] . '). Please try again.');
    }
    if ($upload['size'] > 200 * 1024 * 1024) {
        fail('The file is larger than the 200 MB limit.');
    }
    if (strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION)) !== 'zip') {
        fail('Please upload a .zip file.');
    }
    // the file's type is checked from its content, not just its name
    if (function_exists('finfo_open')) {
        $fileInfo = new finfo(FILEINFO_MIME_TYPE);
        $type = $fileInfo->file($upload['tmp_name']);
        if ($type !== 'application/zip' && $type !== 'application/x-zip-compressed') {
            fail('That file isn\'t a zip file.');
        }
    }
}

// the options
$single = isset($_POST['single']) && $_POST['single'] !== '';
// Docsify pages keep hidden notes for going back to Grav exactly only when asked; without them they're cleaner
$keepNotes = isset($_POST['keep_notes']) && $_POST['keep_notes'] !== '';
$siteUrl = '';
if (isset($_POST['site_url'])) {
    $siteUrl = trim((string)$_POST['site_url']);
}
if ($siteUrl !== '' && preg_match('#^https?://\S+$#', $siteUrl) !== 1) {
    fail('The original site address should start with https:// (for example https://example.org).');
}

// a temporary folder for this conversion, removed however the request ends (fail() exits, which would skip
// any clean-up written after it, so it's registered to run at shutdown)
$work = sys_get_temp_dir() . '/opg-' . bin2hex(random_bytes(8));
// 0700: only the web server can read the uploaded pages while they're being converted
mkdir($work . '/in', 0700, true);
mkdir($work . '/out', 0700, true);
register_shutdown_function('removeFolder', $work);

$searchFolder = $work . '/in';
if ($repo !== null) {
    downloadRepoZip($repo, $work . '/repo.zip');
    unzipPages($work . '/repo.zip', $work . '/in');
    // the zip holds one folder (repo-branch on GitHub, repo on Codeberg); a folder in the address (such as docs) is inside it
    $topFolders = glob($work . '/in/*', GLOB_ONLYDIR);
    if (count($topFolders) === 1 && $repo['folder'] !== '') {
        $searchFolder = $topFolders[0] . '/' . $repo['folder'];
        if (!is_dir($searchFolder)) {
            fail('The folder "' . $repo['folder'] . '" wasn\'t found in that repo.');
        }
    }
    $fileName = $repo['repo'];
} else {
    unzipPages($upload['tmp_name'], $work . '/in');
    $fileName = pathinfo($upload['name'], PATHINFO_FILENAME);
}

// ---- the conversion ----
// A repo address is a Docsify guide site or course, converted to Grav. An uploaded zip is Grav pages (Open Publishing
// Space guides or an Open Course Space course), converted to Docsify – or a Docsify site (such as a Docsify Site
// Starter download), converted to Grav like a repo.
$fromDocsify = $repo !== null;
$hasGravPages = findPagesFolder($searchFolder) !== '' || findCourseFolder($searchFolder) !== '';
if ($repo === null && !$hasGravPages && findDocsifyFolder($searchFolder) !== '') {
    $fromDocsify = true;
}
// for messages: where the Docsify site came from
$source = 'that repo';
if ($repo === null) {
    $source = 'that zip';
}

$course = null;
// a whole Open Course Space site (its Courses page and courses), and the courses converted, each a Site
$courseSite = null;
$courses = [];
// tips for bridge-notes.txt
$tips = [];

if ($fromDocsify) {
    $docsifyFolder = findDocsifyFolder($searchFolder);
    if ($docsifyFolder === '') {
        if (findPagesFolder($searchFolder) !== '') {
            fail('That repo has Grav pages, not a Docsify site. To move them to Docsify, zip its pages folder and use "Grav to Docsify".');
        }
        fail('No Docsify guide site or course was found in that repo. This bridge works with guide sites and courses: a home.md, and a _sidebar.md listing their pages.');
    }
    $direction = 'grav';
    if (CourseSite::isDocsifySite($docsifyFolder)) {
        // several courses this converter made: the Courses page and a folder for each course
        $courseSite = new CourseSite();
        $courseSite->toGrav($docsifyFolder, $work . '/out/pages');
        if (count($courseSite->courses) === 0) {
            fail('No courses were found in the Docsify site\'s folders.');
        }
        $courses = $courseSite->courses;
        $course = $courses[0];
        $guides = [];
        $warnings = array_values(array_unique($courseSite->notes));
        $tips = ['put the folders in pages (the Courses page and each course\'s folder) in your Open Course Space site\'s '
            . 'user/pages folder – replacing those of the same name, if there are any'];
    } elseif (isDocsifyCourse($docsifyFolder)) {
        // a course: an Open Course Space course folder
        $reader = new CourseDocsifyReader();
        $course = $reader->read($docsifyFolder);
        (new CourseGravWriter())->write($course, $work . '/out/pages');
        $guides = [];
        $warnings = array_values(array_unique($reader->notes));
        $tips = ['put the course\'s folder (' . $course->courseFolder . ') in your Open Course Space site\'s user/pages folder – '
            . 'replacing the course of the same name, if there is one'];
        if ($course->coursePage !== null && $course->coursePage->title() === 'My Course') {
            $tips[] = 'to give the course its own name, set Course Title on the course\'s Course tab in Admin, and rename its folder';
        }
        // a Docsify course has no card description or instructor to move
        if ($course->coursePage !== null && $course->coursePage->setting('description') === '') {
            $tips[] = 'for the course\'s card on the Courses page, set Course Card Description and Instructor(s) on its Course tab in Admin';
        }
    }
} elseif (findCourseFolder($searchFolder) !== '') {
    // an Open Course Space course: a Docsify course, laid out like the Docsify Open Course Starter Kit
    $direction = 'docsify';
    $guides = [];
    if (countFiles($searchFolder, 'course.md') > 1) {
        // a whole Open Course Space site: its Courses page becomes the Docsify site's home page, with a folder for each course
        $courseSite = new CourseSite();
        $courseSite->toDocsify(dirname(findCourseFolder($searchFolder)), $work . '/out', $siteUrl);
        if (count($courseSite->courses) === 0) {
            fail('No published courses with a Modules or Weekly Units page were found in that zip.');
        }
        $courses = $courseSite->courses;
        $course = $courses[0];
        $warnings = array_values(array_unique($courseSite->notes));
        // the converter doesn't know the site's name (Grav keeps it outside the pages folder), so the Courses page's navbar is empty
        $tips = ['to show your site\'s name at the top of the Courses page (and on phones), add this to the top _navbar.md: '
            . '- [Your Site Name](home.md ":class=site-title")'];
    } else {
        $pagesFolder = findCourseFolder($searchFolder);
        $reader = new CourseGravReader();
        $course = $reader->read($pagesFolder);
        if ($course->modulesPage === null) {
            fail('No Modules page was found in that course. The bridge moves a course\'s modules: its Modules page (module.md, or 30.modules from the Common Cartridge Converter) or Weekly Units page.');
        }
        $writer = new CourseDocsifyWriter();
        $writer->write($course, $pagesFolder, $work . '/out', $siteUrl);
        $warnings = array_values(array_unique(array_merge($reader->notes, $writer->warnings)));
    }
    $tips[] = 'to use your Grav site\'s favicon, copy it from user/themes/mytheme/images/favicon/ into the Docsify site and add '
        . '&loadFavicon= with its file name (such as favicon.png) to the Docsify-This link';
    // a course footer kept as _footer.md in a course folder (the top one is already in the Docsify-This link)
    $footers = glob($work . '/out/*/_footer.md');
    if (count($footers) > 0 && !is_file($work . '/out/_footer.md')) {
        $tips[] = 'to show the course footer (_footer.md), add &loadFooter=_footer.md to the Docsify-This link';
    }
    // Open Course Space updates a course home's This Week section by date; a Docsify page can't, so it stays as moved
    $thisWeek = false;
    foreach (array_merge(glob($work . '/out/home.md'), glob($work . '/out/*/home.md')) as $home) {
        if (stripos(file_get_contents($home), 'This Week') !== false) {
            $thisWeek = true;
        }
    }
    if ($thisWeek) {
        $tips[] = '"What\'s Happening This Week" and the reminders on a course home page are moved as they are today. Docsify '
            . 'doesn\'t update them by date, so edit the course\'s home.md as the term goes on – or rename the section, for '
            . 'example to "Coming Up"';
    }
}

if ($fromDocsify && $course === null) {
    if (isCourseSite($docsifyFolder)) {
        fail(ucfirst($source) . ' has courses in folders, like the Docsify Open MultiCourse Starter Kit. This bridge works with one course, or with guides.');
    }
    $reader = new DocsifyReader();
    $site = $reader->read($docsifyFolder);
    if (count($site->guides) === 0) {
        fail('No guides or course were found in the Docsify site in ' . $source . '. This bridge works with guide sites and courses: a home.md, and a _sidebar.md listing their pages. Single pages, blogs and sites of topic pages aren\'t moved.');
    }
    // a pages folder, for the Grav site's user folder
    (new GravWriter())->write($site, $work . '/out/pages');
    $guides = $site->guides;
    $warnings = array_values(array_unique($reader->notes));
    // the site's home page: the Guides page, or a single guide's home when there's no Guides page
    $homeTitle = $site->guides[0]->title();
    $homePage = '/' . $site->guides[0]->slug();
    if ($site->guidesPage !== null) {
        $homeTitle = 'the ' . $site->guidesPage->title() . ' page';
        $homePage = '/' . $site->guidesPage->slug();
    }
    $tips = ['to start your site on ' . $homeTitle . ', set Home Page to ' . $homePage . ' in Configuration → System'];
    // the site's name is a Grav setting outside the pages folder, so it's a tip; Quark 2's header shows a logo, not the name
    $nameTip = 'to use your site\'s name in browser tabs and search results, set Site Title';
    if ($site->name !== '') {
        $nameTip = 'to use "' . $site->name . '" as your site\'s name in browser tabs and search results, set Site Title to it';
    }
    $tips[] = $nameTip . ' in Configuration → Site. The header shows a logo: to replace the Grav logo, add your own as '
        . 'Custom Logo in Themes → My Theme (Quark 2 Options tab)';
} elseif ($course === null) {
    $pagesFolder = findPagesFolder($searchFolder);
    if ($pagesFolder === '') {
        fail('No Grav pages or Docsify site were found in that zip. For Grav to Docsify, zip your site\'s user/pages folder (or a course\'s own folder, with its course.md). For Docsify to Grav, zip the Docsify site (with its home.md and _sidebar.md).');
    }
    $direction = 'docsify';
    $reader = new GravReader();
    $site = $reader->read($pagesFolder);
    if (count($site->guides) === 0) {
        fail('No published guides were found in that zip. A guide that\'s switched off (Published turned off) isn\'t moved.');
    }
    if ($site->isSingleGuide()) {
        $single = true;
    }
    $writer = new DocsifyWriter();
    $writer->write($site, $pagesFolder, $work . '/out', $single, $siteUrl);
    $guides = $site->guides;
    if ($single) {
        $guides = array_slice($site->guides, 0, 1);
    }
    $warnings = array_values(array_unique(array_merge($reader->notes, $writer->warnings)));
    // the converter doesn't know the site's name or favicon (Grav keeps them outside the pages folder), so it can't add them
    $tips = ['to use your Grav site\'s favicon, copy it from user/themes/mytheme/images/favicon/ into the Docsify site and add '
        . '&loadFavicon= with its file name (such as favicon.png) to the Docsify-This link'];
    // (a single guide site already has its name in _navbar.md)
    if (!$single) {
        array_unshift($tips, 'to show your site\'s name at the top of pages without a sidebar (and on phones), add this as the first line of '
            . 'each _navbar.md: - [Your Site Name](home.md ":class=site-title")');
    }
}
// a Docsify site's colour and its Docsify-This links, for guides and courses moved to Grav
if ($direction === 'grav') {
    $tips[] = 'to match your Docsify site\'s colour, set Accent Color to ' . findDocsifyColour($docsifyFolder)
        . ' in Themes → My Theme';
    if (hasOwnDocsifyThisLinks($work . '/out/pages', $repo)) {
        $tips[] = 'links to Docsify-This (such as "Present this session") show the pages in your repo, not your Grav site – '
            . 'so edits made in Grav show there once the repo is updated';
    }
}
if ($course !== null && count($courses) === 0) {
    $courses = [$course];
}
if ($direction === 'docsify' && !$keepNotes) {
    Helpers::removeGravNotes($work . '/out');
}
// a Docsify download starts its notes with how to publish it, named after its guide or course
$publish = [];
if ($direction === 'docsify') {
    $siteName = 'Your Site Name';
    if (count($courses) === 1 && $courses[0]->coursePage !== null) {
        $siteName = $courses[0]->coursePage->title();
    } elseif (count($courses) === 0 && count($guides) === 1) {
        $siteName = $guides[0]->title();
    }
    $publish = publishSteps($work . '/out', $siteName);
}
writeNotes($work . '/out/bridge-notes.txt', $guides, $warnings, $tips, $courses, $publish);

// ---- a preview: sample pages instead of the zip ----

if ($previewMode) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, no-store');
    $preview = new Preview($work . '/out');
    $pages = $preview->samplePages($direction, $course !== null, $courseSite !== null);
    if (count($pages) === 0) {
        fail('There were no pages to preview.');
    }
    echo json_encode(['direction' => $direction, 'pages' => $pages, 'warnings' => $warnings]);
    exit;
}

// ---- the download ----

$resultZip = $work . '/result.zip';
zipFolder($work . '/out', $resultZip);

$baseName = strtolower($fileName);
$baseName = trim(preg_replace('/[^a-z0-9-]+/', '-', $baseName), '-');
if ($baseName === '') {
    $baseName = 'guides';
}
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $baseName . '-' . $direction . '.zip"');
header('Content-Length: ' . filesize($resultZip));
// each download is made for one request, so it isn't kept in any cache
header('Cache-Control: no-cache, no-store');
header('Pragma: no-cache');
// the page reads these to say what happened
header('X-Converted-To: ' . $direction);
header('X-Guides-Converted: ' . count($guides));
if ($courseSite !== null) {
    header('X-Courses-Converted: ' . count($courses));
} elseif ($course !== null) {
    header('X-Modules-Converted: ' . count($course->modulesPage->children));
}
header('X-Warnings: ' . count($warnings));
readfile($resultZip);
