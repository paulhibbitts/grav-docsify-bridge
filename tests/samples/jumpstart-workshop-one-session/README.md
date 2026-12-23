# My Open Workshop

A workshop site made with [Docsify Site Starter](https://docsify-site-starter.hibbittsdesign.org/), shown by [Docsify-This](https://docsify-this.net).

## Working on this workshop

### View it

1. Make sure this repository is public.
2. Open the workshop with Docsify-This: [My Open Workshop](https://docsify-this.net/?basePath=https://raw.githubusercontent.com/YOUR-NAME/YOUR-REPO/main&homepage=home.md&sidebar=true&loadSidebar=_sidebar.md&loadNavbar=_navbar.md&searchbox=true&dark-mode=auto&name=My%20Open%20Workshop&edit-link=https://github.com/YOUR-NAME/YOUR-REPO&edit-link-text=Workshop%20files%20on%20GitHub&edit-link-emoji=file_folder)
3. Share that link with your participants.

Not showing? Check that this repository is public and `home.md` is at its top level, not inside a folder, then try again in a few minutes.

In the links in this README, replace YOUR-NAME and YOUR-REPO with your GitHub name and this repository's name (for Codeberg, use https://raw.codeberg.page/YOUR-NAME/YOUR-REPO in place of the raw.githubusercontent.com address, and https://codeberg.org/YOUR-NAME/YOUR-REPO/src/branch/main/home.md in place of the github.com one).

### Edit it

Each page is a Markdown file, such as `home.md` and `session-01.md`. The sidebar is `_sidebar.md` and the navbar `_navbar.md`.

To change a page, open its `.md` file in this repository, choose **Edit** (the pencil on GitHub), then **Commit changes** – the workshop updates within a few minutes. Or use any Markdown or text editor you prefer, and upload the changed file to the same place.

A few bits of a page style how it looks, such as `':class=banner-image'` after a banner and `<span class='badge'>` around an activity's time – leave them as they are when you edit the text around them.

New to Markdown? [Learn it in 60 seconds](https://commonmark.org/help/), and keep the [Markdown Guide cheat sheet](https://www.markdownguide.org/cheat-sheet/) handy.

Drafting with help from a generative AI tool? Markdown is the plain text these tools already use, so a draft drops straight in and stays easy to edit by hand. Ask it to reply in Markdown, then assess and modify as required before adding it to the page's `.md` file.

### Before you share it

The "Add your feedback form" link in `_sidebar.md` (and on the Keep Going page) opens Google Forms – replace it with your own link and name, or remove it.

Replace the sample text on each page – when and where it is, what people leave with and what to set up in `home.md`, the session's learning objectives, outline and activities, the steps in `setup.md`, and the contact details in `contact.md`.

The session page's **Present this session** link opens it on Docsify-This in large type and dark mode, with the arrow keys moving between pages – for a projector or shared screen. `resources.md` has it too. In those links, replace YOUR-NAME and YOUR-REPO with your user name and the repository's name (or paste its address above before downloading).

Swap a session's banner (`images/session-01.jpg` and on, each named after its page) for your own photo of the same name, and change `Image Description` in the first line of that page to a few words describing it. The Welcome banner, `images/welcome.jpg`, works the same way.

Want different fonts or other page styling? Change them now, as it gives the workshop an updated link – see **Change its appearance in Docsify-This** below.

### When you want more

To change the same words in many files at once, such as a time or "Add a learning objective", on GitHub press `.` on this repository's page to open it in github.dev, use **Search** (the magnifying glass) to replace them in every file, then **Commit & Push** under **Source Control** (on Codeberg, use a desktop editor with Replace in Files, such as VS Code). Turn on **Match Whole Word** (the `ab` button in the search box) first, so "Session 1" doesn't also change "Session 10".

To add a session later, copy the last session's file (such as `session-01.md` to `session-02.md`), change its title, time and Present this session link, then add its lines in `_sidebar.md`, `home.md` and `resources.md`. To remove a session, delete its file and its lines in the same files. The home page icon is on the first line of `home.md` – swap in any free [Font Awesome](https://fontawesome.com/search?ic=free) icon name.

To add a license later, create `_footer.md` with your license line, such as `This work is licensed under a [Creative Commons Attribution 4.0 International License](https://creativecommons.org/licenses/by/4.0/).`, then add `&loadFooter=_footer.md` to the Docsify-This link.

The same pages can be reused elsewhere, such as inside your LMS or another platform. For the session, use https://docsify-this.net/?basePath=https://raw.githubusercontent.com/YOUR-NAME/YOUR-REPO/main&homepage=session-01.md&max-width=100&hide-credits=true – change `session-01` to another page. Many LMSs show a page from its address alone, such as a Canvas External URL module item or a Moodle URL resource set to Embed, or add it in an `<iframe>` as in [Embedding Docsify-This Pages into Other Platforms](https://docsify-this.net/#/?id=embedding-docsify-this-pages-into-other-platforms). For an "On this page" box at the top of the page, add `&toc=true` to the end of the address.

Embedded pages are light, as most LMSs are. If yours has a dark mode, add `&dark-mode=auto` to the end of the address.

### Good to know

docsify-this.net asks search engines and AI crawlers to skip its page addresses, including your workshop's. Your Markdown files are in this repository, where GitHub's or Codeberg's own rules apply.

Math and diagrams work as is. Write math between `$` signs, such as `$E = mc^2$` (or `$$` for a line of its own). A diagram is a `mermaid` code block, such as:

```mermaid
flowchart LR
  Read --> Discuss --> Apply
```

Outgrowing Docsify? The [Grav Docsify Bridge](https://grav-docsify-bridge.hibbittsdesign.org/) moves this workshop to Grav, as an Open Course Space site.

### Change its appearance in Docsify-This

To change its fonts, colors or other page styling, [open it in the Docsify-This Web Page Builder](https://docsify-this.net/?show-page-options=true&url-field=https://github.com/YOUR-NAME/YOUR-REPO/blob/main/home.md&sidebar=true&loadSidebar=true&loadNavbar=true&searchbox=true&dark-mode=auto&name=My%20Open%20Workshop&edit-link-checkbox=true&edit-link-type=repo&edit-link-text=Workshop%20files%20on%20GitHub) – its current settings are filled in. Then choose **Publish as a Web Page** for an updated link to share in place of the old one, starting with **View it** above (see [Loading Web Page Builder Configurations](https://docsify-this.net/#/?id=loading-web-page-builder-configurations) for how this works).

<details>
<summary>Its current settings</summary>

The [URL parameters](https://docsify-this.net/#/?id=page-appearance-url-parameters-basic) in its Docsify-This link, one per line:

```
basePath=https://raw.githubusercontent.com/YOUR-NAME/YOUR-REPO/main
homepage=home.md
sidebar=true
loadSidebar=_sidebar.md
loadNavbar=_navbar.md
searchbox=true
dark-mode=auto
name=My%20Open%20Workshop
edit-link=https://github.com/YOUR-NAME/YOUR-REPO
edit-link-text=Workshop%20files%20on%20GitHub
edit-link-emoji=file_folder
```

</details>

To show Previous/Next links at the end of each page, and move between pages with the ← and → keys, add `&pagination=true` to the Docsify-This link.
