<!-- SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com> -->
<!-- SPDX-License-Identifier: GPL-3.0-or-later -->

# WP Media Helper

A WordPress plugin that streamlines media selection and attachment from the
post editor, with an optional integration for externally-hosted media
directories (e.g. Nextcloud).

## Problem

The native WordPress media workflow has two friction points:

1. **Attaching media to a post** requires leaving the editor and navigating to
   a separate screen. The native media library displays small, square-cropped
   thumbnails that make photo selection tedious.
2. **Registering files from an external directory** (mounted read-only) adds a
   third step on yet another admin page. Plugins such as
   [Bulk Media Register](https://wordpress.org/plugins/bulk-media-register/)
   solve this but require staying on their own page during an AJAX import loop.

## Solution

WP Media Helper adds a **Media** panel to the Gutenberg sidebar — modelled on
the native *Featured Image* panel — that lets users manage attached media
without leaving the post editor.

The gallery uses aspect-ratio-preserving thumbnails (inspired by mobile photo
gallery apps), making it far easier to browse and select photos than the
native square-crop grid.

The panel presents a unified view of **all files matching the filter**,
regardless of their origin: files already in the WordPress media library and
files only present on a configured external filesystem are shown together.
Whether a file needs to be registered first is an invisible implementation
detail.

### Workflow

1. Open or create a post.
2. In the **Media** sidebar panel, review or edit the filter string
   (pre-filled according to the configured filter pattern, editable).
3. Browse the matching files in the gallery. Files already attached to other
   posts are hidden by default; a toggle reveals them with a red warning icon.
4. Select the files to attach.
5. Click **Confirm**: the plugin registers any unregistered files and attaches
   all selected files to the post in a single server-side operation.

## Requirements

- WordPress 6.x or later (block editor).
- PHP 8.1 or later.

External directory integration requires the directory to be accessible
read-only by the web server, but this feature is entirely optional.

## Supported File Types

All MIME types allowed by the WordPress installation are supported (images,
videos, GPX tracks, etc.).

## Configuration

All settings are managed on the plugin's **Settings** page
(*Settings → Media Helper*).

| Setting | Description |
|---------|-------------|
| **External media directories** | Optional. One or more absolute server paths to external media roots, each located inside the WordPress uploads directory (see [Allowed base directory](#allowed-base-directory)). Leave empty to use only the standard WordPress media library. |
| **Path pattern** | Optional. A **hint** for finding new files quickly: the subdirectory where the files of a date are likely to be, for example `{date:Y}/{date:m}/{date:d}` (placeholders `{date:...}` and `{source}`). The directories of the requested day and of the days around it are checked right away. It does not decide which files belong to a day: files are placed on a day by their date, wherever they are. |
| **Name date patterns** | Optional. One pattern per line, tried in order; the first that matches a file name gives its date. A pattern says how the date is written in the name: `{date:Ymd}`, `IMG_{date:Ymd}_{date:His}`. Letters: `Y` year, `m` month, `d` day, `H` hour, `i` minute, `s` second, `v` milliseconds; `[ ... ]` is an optional part (`{date:Ymd}[_{date:His}]`), `*` any characters, `\` makes the next character literal. A pattern is searched anywhere in the name and a digit next to a date field never continues it. Presets (Android, Pixel, Samsung, screenshots, WhatsApp, separators, any date) can be added from a menu and a test field shows the date a name gives. Common forms such as `20261002_121549` or `2026-10-02` are recognised after your patterns without any. A date alone is placed at 12:00. |
| **Photos** | The capture date of JPEG and TIFF photos (IPTC, else EXIF) is used before the modification time when the name has no date. When the name has a day only (`20261002-trip.jpg`), the capture **time** replaces the 12:00 default if the photo was taken the same day; a photo taken another day keeps 12:00. It is read once, when the file is indexed, and again only if the file changes. |
| **Files without a date in their name** | Whether to use the modification time of the file (on by default). When off, such a file is not placed on any day. |
| **Maximum entries per page** | Number of media items shown per page in the editor panel, and the maximum number of items accepted by a single bulk action. Whole number between 1 and 500, default 100. |
| **State** and order | The sources are an **ordered list**; each file belongs to the first source whose directory contains it, so put narrow sources (`photos`) before broad ones (`uploads`). *Active*: its files are listed and can be imported. *Disabled*: ignored as if it did not exist, its files fall to the sources that follow. *Excluded*: lists nothing, and no other source lists its files either. |

The panel starts at the day a post was published (published, scheduled or private posts) when
no date was chosen for it, and at today for a draft.

See [Dates in WP Media Helper](docs/IA/date-model.md) for how the panel date, the
patterns, the attachment date and the dates of the files relate, and why a date in a
folder name can be misleading.

The settings page shows each source as a card (position, name, state, the buttons to move it, add a
source before or after it, or remove it; drag it by its handle). Its settings open under it, with
the rarely used ones in *Advanced settings*. The root directory is chosen with **Browse…**, which lists
the directories below the uploads directory one level at a time (click one to go into it, *Select* to
choose it, or *Use* for the directory shown); typing the path still works. Private or technical
directories that no source above them lists are shown, marked. An *Index* table below shows the state of each source
with a *Re-scan now* button, and *Reset* is a closed block at the bottom.

Each external directory can define its own path pattern and optional filter
pattern. This makes it possible to target different user trees without scanning
large directory hierarchies.

### Quick start: the uploads directory

When no source covers the WordPress uploads directory, the settings page offers
**Use the uploads directory**: it adds one source on that directory, last in the list,
with default settings. Files dropped there by FTP, Nextcloud, a camera uploader or
another plugin can then be listed and imported; files already in the Media Library
show as imported. Nothing is scanned until you use the button.

The uploads directory may also hold private or technical files, so a built-in list of
directories is **never listed** by a source that contains them: `woocommerce_uploads`,
`wc-logs`, `wpcf7_uploads`, `cache`, `backup*`, `backups`, `ai1wm-backups`, `wpforms`,
`elementor`, `sucuri`, `bulk-media-register-tmp`, plus the thumbnail cache and directories starting with a dot. The
site owner can change the list in code with the `wp_media_helper_excluded_directories`
filter. **It is a default, not a guarantee**: a private directory that is not on it can
still be listed and imported by users who may upload. If you keep private files in uploads,
do not use this button; add a dedicated directory as a source instead. A source whose
root is one of these directories (a deliberate choice) is not affected.

## Allowed base directory

Every external source root must be a
sub-directory of the WordPress uploads directory (for example
`wp-content/uploads/nextcloud`). A source whose root is outside it is
rejected when saving, and a source already stored outside it is disabled and
flagged with a warning on the settings page. A root may be the uploads directory
itself (type `.`). The thumbnail cache (see [Thumbnails](#thumbnails)) is never listed
as media, even inside a source root, and no root can be inside it. Two sources cannot have the same root;
a source whose directory is inside an earlier source's is flagged as shadowed.

In the settings screen the base directory is displayed in front of the *Root
directory* field, and you only type the path below it (for example
`nextcloud/photos`). The plugin still stores the absolute path. A value starting
with `/` is treated as an absolute path and must itself be inside the base.
When the restriction is lifted, the field asks for an absolute path again.

With Docker, mount the directories you want to expose inside the uploads
directory, read-only:

```yaml
services:
  wordpress:
    volumes:
      - /srv/nextcloud/data/alice/files/Photos:/var/www/html/wp-content/uploads/nextcloud/photos:ro
```

The site owner can move the base directory, or lift the restriction, from
`wp-config.php` or a plugin; it cannot be changed from the admin screen:

```php
// A different base directory.
define( 'WP_MEDIA_HELPER_ALLOWED_BASE', '/srv/media' );

// Or through a filter. Return false to remove the restriction.
add_filter( 'wp_media_helper_allowed_base', static fn () => '/srv/media' );
```

### Public access to files under uploads

Web servers normally serve the uploads directory, so **anything mounted there
can be downloaded by anyone who knows or guesses its URL**, even though the
plugin itself never exposes these URLs. The same holds for the thumbnail cache,
which publishes thumbnails of private images. The settings page lists the
public URL prefix of each source. If the files are private, block HTTP access to them in
the web-server configuration:

```apache
# Apache, in the virtual host
<Location "/wp-content/uploads/nextcloud">
    Require all denied
</Location>
```

```nginx
# nginx
location ^~ /wp-content/uploads/nextcloud/ { deny all; }
```

Adjust the URL prefix to your mount point. Also make sure scripts cannot run from
these directories: a `.php` file added to a source by anyone who can write to it
would otherwise be executed by a server that runs PHP in uploads.

```apache
# Apache: no script execution under the source directory
<Directory "/var/www/html/wp-content/uploads/nextcloud">
    php_flag engine off
    Options -ExecCGI
    RemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8
</Directory>
```

```nginx
# nginx: refuse PHP below the source directory
# (place it before the generic "location ~ \.php$" block)
location ~* ^/wp-content/uploads/nextcloud/.*\.php$ { deny all; }
```

The plugin does not write these
rules itself: read-only mounts cannot hold an `.htaccess` file, nginx ignores
it, and a future feature may need to serve some of these files. The plugin's
own index (`wp-media-helper-index`) is protected by an `.htaccess` file and an
`index.php`, which nginx ignores: on nginx, deny
`/wp-content/uploads/wp-media-helper-index/` explicitly (see weakness R2 in the
[security audit](docs/IA/security-audit.md)).

## Compatibility with the WordPress Media Library

Importing a file registers it the way WordPress does, so it shows up in the
Media Library like any other media and works with other plugins:

- the file stays where it is; nothing is copied, moved or renamed, and no file is
  created at registration;
- the attachment records the path relative to the uploads directory, a public URL
  (file names with spaces, `#`, `%` or accents are percent-encoded in URLs), the
  dimensions, size and EXIF data of images, and the audio and video metadata;
- the attachment date is the capture date of the image (or the creation date of a
  video), else a date written in the file name such as `20261002_121549`, else
  the modification time of the file. This order is provisional;
- a file that already has an attachment, whichever tool created it (for example
  Bulk Media Register), is recognised and reused: no duplicate, and it is shown as
  already in the library;
- *Remove from library* (advanced mode) deletes the attachments of the file whichever
  tool created them, with their metadata, and never a file. Thumbnails of that attachment
  are deleted from the cache. It is shown in red and asks for a confirmation that says what is lost, and a
  refusal (a method that protects the media, a missing right) is reported with its reason. The simple mode does not offer it: it only *attaches* and
  *detaches* a file, and a detached file keeps its attachment and its metadata;

Only files inside the uploads directory can be registered.

## Thumbnails

Importing creates no file. The sizes of an imported image (`thumbnail`, `medium`,
`large`, and the sizes added by the theme) are created in a **single cache directory
for the whole site**, `wp-content/uploads/thumbnails` by default, so the originals can
stay read-only. The layout is `thumbnails/<folder of the original below uploads>/<name>-<W>x<H>.<ext>`,
the one used by Thumbnails Folder: its existing files are reused, with its URLs.

- A size is created when WordPress asks for it (page rendering, media library) and
  does not exist yet, and in the background after the import by a WP-Cron event. The
  event is scheduled even when `DISABLE_WP_CRON` is set (that constant only stops WP-Cron from
  starting at page views; a system cron runs `wp cron event run --due-now`, and an event nobody runs just waits);
  the filter `wp_media_helper_background_thumbnails` turns it off. A request for a thumbnail URL never creates anything.
- **Which images.** The sizes are looked after for the images registered by this plugin and for any image whose file is under the directory of an
  active source, whichever tool registered its attachment (a library registered by an older version, or by another plugin). For the latter the
  plugin writes nothing to the attachment but the new size in its metadata, and the file in the cache; a size that WordPress made beside the original
  and that is still right is left as it is. This is about the sizes only: what the plugin may remove stays limited to the attachments it created.
- **A size whose definition changed is made again.** The plugin keeps a fingerprint of the registered sizes (name, width, height, crop).
  When it changes (a size added, removed or redefined: another page format for the print sizes of a book, a theme update), a catch-up event
  goes through the images in batches within a time budget, making the sizes they miss and those whose stored dimensions differ from the
  new definition, and schedules itself again where it stopped (it needs a cron that runs, like the creation after an import). A size asked for
  by a page whose stored dimensions are stale is made again at once. The first look at the fingerprint only records it: for the images
  that exist already, run the command below once. The filter `wp_media_helper_catch_up_thumbnails` turns the catch-up off.
- `wp media-helper thumbnails generate` makes the sizes by hand, and can be run again at any time (it only makes what is missing):
  `--size=<names>` limits it to some sizes, `--stale` also makes again the sizes whose dimensions differ from their current
  definition (a size redefined, for example for another page format), `--post-ids=<ids>` to the images used by posts
  (their content, featured image and attached children), `--prefix=<paths>`, `--from=<Y-m-d>` / `--to=<Y-m-d>` (date of the
  attachment) and `--limit=<n>` narrow the images, `--dry-run` says what would be made. It reports, by size, what was missing, stale,
  made and failed. The files of a stale size made again stay in the cache until the attachment is deleted.
- Sizes not smaller than the original are not created: WordPress uses the full image.
  The original is never modified, and the orientation of a photo is applied to the
  thumbnail only.
- Only attachments imported by this plugin get new sizes. Attachments from other tools
  keep theirs; those already in the cache are served from there.
- Deleting an attachment deletes its thumbnails, never the original.
- **Previews in the editor panel.** Each listed image, imported or not, shows a preview
  that keeps its proportions, in two sizes (long edge 320 and 640 px, never enlarged),
  stored in the same cache. The panel also shows how many files match the filters.
- **The gallery.** The panel lists files as thumbnails that keep their proportions, over the whole
  width of the panel, 1, 2 or 3 per row (remembered in the browser), with an infinite scroll in lots
  of *maximum entries*. A paperclip on each thumbnail shows the attachment: green, attached to
  this post; red with a lock, attached to another post; crossed out, not attached. Small badges
  show files in the Media Library and files in the trash. A click opens the **detail sheet** of the file
  (large preview, type, dimensions, size, date and where it comes from, source, state and actions,
  with previous and next buttons and the arrow keys). *Download the original* in the sheet sends the file as it is on the disk, in its original format
  (for users who may upload; a file of an active source only; not for a file in the trash). A right click, the ⋮ button shown on hover and
  focus (always shown on a touch screen) or the menu key of the keyboard opens the menu of the file
  (*Details*, its actions, *Select*), which the arrow keys and Escape drive.
- **Featured image.** *Set as featured image* (in the menu and the sheet, for images, when the post
  type has a featured image) imports the file if it is not in the Media Library yet and makes it the
  featured image of the post being edited; the tile shows a star, and *Remove featured image*
  undoes it. There is only one, so there is no bulk action. Like any change in the editor it is
  saved with *Update*. Holding a thumbnail still for one second, with a finger or a mouse (or Ctrl/Shift+click, or the *Select* button) enters
  selection mode, with a mark on every thumbnail and the bulk actions above. The list is not replaced
  behind your back: when files appear, a notice offers to refresh it. When it is not in the cache yet the browser asks an authenticated endpoint
  (`admin-ajax.php?action=wp_media_helper_thumbnail`) that creates and returns it; only
  the rows on screen are loaded. Only users who may upload see previews, and only for
  images of an active source. An image too small to be reduced is sent as it is
  (up to 1 MB).
- The cache directory is the same for every source and is never listed as media. It
  can be moved, still inside the uploads directory, with the
  `wp_media_helper_thumbnail_cache_dir` filter. Other filters:
  `wp_media_helper_background_thumbnails` (force or prevent the background event) and
  `wp_media_helper_thumbnail_max_pixels` (images larger than 100 megapixels are skipped).

## The trash

*Move to trash* (bulk action and per-item action, in red) takes a file out of the gallery for the whole site, for
example a photo that is not meant to be published. **The file itself is never touched**: it stays on the disk, and may
be in a read-only source. What goes is everything WordPress knows about it: its entries in the media library are
deleted (title, caption, description), so it disappears from every post it was attached to, and if it was the featured
image of the post being edited, the featured image is removed. The file can be restored to the gallery, but not what was lost, so the panel asks for a
confirmation that says what will be lost, including the other posts concerned. An image inserted in a post as a block
keeps showing, because the file is still there. A trashed file is not offered for import or attach, has no preview,
and its thumbnails are deleted from the cache.

Users who may see the trash get a *Show the trash* checkbox that lists the trashed files marked *In the trash*, with
*Restore from trash* to put one back in the gallery. Restoring does not attach it again and does not bring back the
deleted media library entry (keeping those properties is a possible later improvement).

By default whoever can upload files can trash, restore and see the trash. A site can restrict that in code with the
filters `wp_media_helper_can_trash_files` and `wp_media_helper_can_see_trash` (the former names
`wp_media_helper_can_hide_files` and `wp_media_helper_can_see_hidden_files` still work). Trashing also needs the
permission to delete the attachments of the file. A renamed or moved file loses its trash flag.

## Pausing the indexing

`wp media-helper pause` stops the background indexing: the cron passes, the *Re-scan now* buttons and the quick scan of the panel.
The panel, the imports, the trash and the gallery block keep working on the index as it is. `wp media-helper resume` starts it again
and `wp media-helper status` tells which state it is in. The pause survives restarts and a reset. The constant
`WP_MEDIA_HELPER_PAUSED` (in `wp-config.php`) forces it for sites controlled by code. See [slice 049](docs/slices/049-pause-and-path-remap.md).

### Moving the files to other directories

After the files are mounted elsewhere (new mount next to the old one, new source configured), `wp media-helper paths remap --from=<old prefix>
--to=<new prefix> --source=<new source id>` (or `--map=<file>` with lines `old new source`) rewrites the paths of the attachments and of
the index, keeping the attachment IDs, the trash and the dates set by hand, and moves the thumbnails of the cache. It reports and changes
nothing without `--yes`, which needs the indexing to be paused. `--undo=<run>` puts the paths back. The contents that carry an old address
are counted and the `wp search-replace` lines to run are printed. Back up the database first.

For scripts, `wp media-helper source list|add|exclude|include|remove` manage the sources with the same checks as the settings page,
`wp media-helper status --format=json` and `paths remap --format=json` give machine-readable answers, and
`wp media-helper index dates` shows the dates held by the index. See the end of slice 049.

`wp media-helper attachments clean` finds, and with `--yes` removes (records only, never a file), the duplicate attachments and those whose file is missing,
with guards on the numbers and a saved list. See [slice 050](docs/slices/050-attachments-clean.md).

## Attachments whose file is gone

When a file of the library disappears (renamed, moved, deleted from the share), the indexing forgets it, but its attachment stays and its image is broken.
A check runs every day, and soon after an indexing pass saw files gone, and keeps the list: a test in *Tools > Site Health*, a notice on the dashboard, the media
library and the settings page, and *Tools > Media orphans* to list them and clean up (ignore, or remove the records, never a file; export as CSV). A directory that is not
mounted is reported as unavailable instead of making every attachment look orphan. See [slice 036](docs/slices/036-source-lifecycle-and-missing-files.md).

## Reset

The bottom of the settings page has a **Reset** section to start again from nothing
(tests, a clean configuration). Pick what to remove, type `RESET` and confirm:

| Item | What it removes |
|------|-----------------|
| Settings and sources | The list of sources and the general settings |
| File index | The index tables (including the trash flags of files), the scan state and the scheduled scans (rebuilt when a source is added) |
| Dates saved with posts | The panel date of every post (off by default: editors chose these dates and they cannot be rebuilt) |
| User preferences | The filters and the panel mode of each user |
| Thumbnails of imported media | The cached sizes of the attachments imported by this plugin |
| The whole thumbnail cache | Every file of the cache directory, including previews of files never imported and files written by other tools (off by default) |
| Media imported by this plugin | Removes them from the Media Library, the files stay on disk (off by default) |

Media files and the files of your sources are never deleted; only thumbnails are.
Only administrators (`manage_options`) can reset, with a nonce and the confirmation word.

## Pagination

The editor panel never loads every matching file at once. Results are sorted
(by date and time, then by name, **across all the sources** listed together),
filtered, then split into pages of **Maximum entries per page** items, with
*Previous* / *Next* controls and a "Page X of Y" indicator. Changing the date
or a filter returns to the first page, and a page number beyond the last page
is clamped to the last one. Selections apply to the visible page only, so a
bulk action can never exceed the configured maximum; the server rejects larger
requests.

## Security

- Every AJAX endpoint checks a capability and a nonce. Importing or attaching
  media requires `upload_files`; removing or detaching an attachment requires
  the matching `delete_post` / `edit_post` capability on that attachment.
- Source roots must be inside the allowed base directory (the uploads
  directory by default), which only the site owner can change.
- File paths sent by the browser are never trusted: they are resolved with
  `realpath()` and accepted only when they point to a regular file below the
  root of an enabled source. `..` segments and symbolic links leaving the root
  are rejected, and the scanner ignores symbolic links.
- Only file types allowed by WordPress (`wp_check_filetype()`) can be
  registered.
- The external media index is stored in a private
  `wp-media-helper-index` folder of the uploads directory (mode `0700`, with
  `index.php` and `.htaccess` guards), not in the system temporary directory.
  On servers that ignore `.htaccess` (for example nginx), deny HTTP access to
  that folder in the server configuration.
- Dates sent by the browser must be valid `Y-m-d` calendar dates, and absolute
  server directories are not sent back to the browser.

See [Constraints and working rules](docs/IA/constraints.md) for the trust
model and the [security audit](docs/IA/security-audit.md) for the known
residual weaknesses.

## External Media Indexing

External directories can contain many files, so the plugin keeps a persistent
index of the files it has discovered, in two database tables, instead of scanning
every source when a page is loaded. Finding the files of a day is a query on that
index (see [Dates in WP Media Helper](docs/IA/date-model.md) for how a file is
given its day).

- **Discovery is incremental.** A directory whose modification time has not
  changed is not read again, so a pass over an unchanged tree costs about one
  `stat` per directory. A file added in a sub-directory is found because that
  directory changed.
- **The first scan is split in runs.** It runs in the background within a time
  budget (15 seconds per run), resumes by itself, and the settings page shows its
  progress. Until it has finished once, the panel says the list may be incomplete.
- **Directory times are only a hint.** Some file systems do not update them and an
  edit in place does not change them. A **full pass** re-reads every directory
  weekly and on demand (*Re-scan now* in the settings), and an incremental pass runs
  every 30 minutes.
- **The path pattern is a hint.** When a day is requested, the directories it
  points to for that day and its neighbours are checked at once, briefly, so files
  just added to today's folder appear immediately.
- **Dot files, symbolic links and anything outside the source root are ignored.**
  Files that disappear are marked missing, then forgotten after 30 days.

Background work uses WordPress cron, which runs when the site is visited. On a site
with little traffic, or with `DISABLE_WP_CRON`, call `wp-cron.php` from a system
cron (for example every five minutes), otherwise the first scan and the periodic
passes may not run.

The index holds no server path: files are identified by their path relative to
the uploads directory, so it stays valid if the site moves. It is a cache: it can
be rebuilt with *Re-scan now*. The tables are not removed when the plugin is
deleted.

## Replacing Other Plugins

For date-based external directory workflows, this plugin is designed to make
the following plugins unnecessary:

- [Bulk Media Register](https://wordpress.org/plugins/bulk-media-register/) —
  media registration from external directories.
- [Thumbnails Folder](https://wordpress.org/plugins/fr-thumbnails-folder/) —
  thumbnail generation into a separate writable directory when source files are
  on a read-only filesystem.

## Related Plugins and Scope Notes

The following plugins are relevant references for future slices:

1. [Simple Image Sizes](https://wordpress.org/plugins/simple-image-sizes/)
   This is directly related to WP Media Helper. A gallery-oriented UI will need
   multiple thumbnail sizes for performance and visual quality.
2. [WP Extra File Types](https://wordpress.org/plugins/wp-extra-file-types/)
   This is optional, but useful for workflows that rely on non-default media
   extensions such as `.gpx` and `.vtt`.
3. [Lightbox PhotoSwipe](https://wordpress.org/plugins/lightbox-photoswipe/)
   This is optional and can be treated as an integration point for front-end
   media viewing.

Current position:

- Thumbnail size management is in direct scope.
- Additional MIME type support and lightbox integration are remembered as
  optional features and should be evaluated after core workflow delivery.

## License

GPL-3.0-or-later — see [LICENSE](LICENSE).

## The floating window

*Open in a floating window* (at the top of the sidebar panel, or in the options menu of the editor, ⋮) shows the same panel in a window over the editor: it is moved by its title bar, resized by its corner, closed by its ×, and the browser remembers its place and size. Handy to keep the photos
at hand next to the content (a second screen, the print version of a post). It is the same code in the same page as the sidebar, so inserting, attaching, the filters and the dialogs work as there; its list and selection are its own. The day or window of dates chosen in one view (sidebar, floating window, modal of the gallery block) is followed at once by the others. It offers 1, 2, 3, 4 or 6 images per row.

## Changing the modes of a link from its badges

On a tile of a file attached to the post with a method that has modes (the icons *web*, *print*...), a click on one of those icons opens a small menu with the choices of the field (the modes), saved at once as they are ticked. It does what the action *Edit modes…* does, in one gesture. It is not offered in
selection mode (a click then selects the tile) nor in the modal of the gallery block.

## Inserting videos and subtitles

*Insert in the content* also works on videos (a video block each) and on WebVTT subtitle files (`.vtt`, in the `tracks` of a video block). When videos and subtitles are inserted together, a dialog shows which video each subtitle was paired with (by name: `film.fr.vtt` goes with
`film.mp4`; with a single video it takes them all) and its language, to be checked or changed before inserting. Subtitles alone go to the video block selected in the editor. Files are registered in the Media Library when needed and never attached to the post.

**Other file types** (a GPX track, for example) are inserted with a template of the settings (*Insertion in the content*): one line per extension, the extension and the block as a JSON object, with `{id}`, `{url}`, `{name}`, `{title}` and `{mime}` for the file, for example
`gpx {"block": "core/shortcode", "attributes": {"text": "[sgpx gpx=\"{url}\"]"}}`. Without a template a file of that type is not insertable: for a GPX track, which the theme shows from the files *attached* to the post, use the action *Attach*. The filter
`wp_media_helper_insert_handlers` gives the templates from code. As long as the setting was never saved, a template for `gpx` is used when the plugin WP GPX Maps (shortcode `sgpx`) is active: a `core/shortcode` block with `[sgpx gpx="{url}"]`, the shortcode that the block `wp-attached-gpx` itself calls; the box of the setting shows it, and saving the setting (even empty) replaces it.

## Adding photos to a gallery block

With a gallery block selected, *Insert in the content* adds the photos at the end of that gallery. The toolbar of the gallery block also has a button, *Add from the Media Helper panel*, that opens the panel (same filters and thumbnails) in a modal:
choose photos and *Add to the gallery*. The number of images per row follows the width of the screen and there is always a choice: 1 or 2 on a narrow screen (a phone held upright), 1 to 3 up to 1000 px (a phone on its side), 3, 4, 6 or 8 above. The last choice is remembered, and the value shown is the closest one the screen offers (an 8 chosen on a computer shows 2 on a phone and is back at 8 on the computer).

## Directories that are not listed

Next to *Files that are not listed* (extensions), the setting *Directories that are not listed* takes **names of directories** (`thumbs`): any directory of that name, at any depth below a source, is never entered (whatever the case of the name), and what was indexed in it disappears at the next pass. It is meant for the thumbnails that
a gallery plugin keeps in a sub-directory of each gallery (NextGEN: `wp-content/gallery/<gallery>/thumbs`). A name only: no slash, no wildcard. Empty by default.

## Where the files were taken (GPS)

A background pass of its own (`wp_media_helper_geo_run`, started after the pass over the sources, own lock, 15 s) reads, once, the GPS of the photographs (`jpg`, `jpeg`, `tif`, `tiff`: EXIF `exif_read_data`) and, for a GPX track, its **start and end points chosen by the time of the points** (not the order of the file, not the
time of the metadata); a file is read again only when its size or time changed. Nothing is sent anywhere. `wp media-helper geo status` counts the files by state and `wp media-helper geo run [--limit=<n>] [--reset]` reads now. The filter `wp_media_helper_read_gps` (default true) turns the reading off. Coordinates stay in the
database and are not printed in public pages. The code of the site (the module Index of Otherguise) reads the result with `wp_media_helper_get_file_geo( $address )` (the filter `wp_media_helper_file_geo`) or, for many files with one query, `wp_media_helper_get_files_geo( $addresses )`; the action `wp_media_helper_places_updated` tells when new positions or places are available: see slice 052. Files outside the uploads directory (for example `wp-content/gallery` of NextGEN) are read when a source covers them, with
the allowed base moved to the content directory: in `wp-config.php` `define( 'WP_MEDIA_HELPER_ALLOWED_BASE', __DIR__ . '/wp-content' );` before the line "That's all, stop editing!" (`WP_CONTENT_DIR` is not defined yet at that point: using it is a fatal error, an HTTP 500), or from a must-use plugin `add_filter( 'wp_media_helper_allowed_base', static fn () => WP_CONTENT_DIR );`. They cannot be registered in the media library.

### The places

Off by default. With the address of a Nominatim-compatible reverse endpoint in the settings (*Places of the photos*), a job in the background looks, newest first, for the place of the positions (hamlet, village, town, county, country) and keeps the whole answer, by cell of 3 decimals (about 100 m) and language: a place is asked for once whatever the
number of photos in it. **Only the rounded coordinates and the language are sent**, with a User-Agent that names the site (and a contact, if given). The public service of OpenStreetMap is held to its usage policy: **at most 4 requests a minute and one at a time**, results cached, a refusal (429, 5xx) stops everything with a back-off that
honours `Retry-After`; it is meant for the photos that arrive, not for a backfill of a large library (about 18,000 places is a matter of days): use an instance of your own or a provider for that, with the setting *requests a minute*. The positions are rounded to a **cell** before they are sent and a cell is asked for once: 3 decimals (about 100 m) by default, 4 (about 10 m) or 5 (about 1 m) with the setting *Places: precision of the cells*, which the public service of OpenStreetMap never gets finer than 3. A cell of 100 m can put a photo taken on a beach or at the edge of a marsh in the sea, outside any commune; a finer cell gives a better place and more cells to ask for. Each precision has its own keys in the cache (forget the places after a change: `geo places reset --all`). `wp media-helper geo places status|run|reset`. The data is OpenStreetMap contributors', under the ODbL: show
the attribution where the places are shown (the answer of the contract carries it). The plugin asks for the `geocodejson` format, whose fields (`locality`, `district`, `city`, `county`, `state`, `country` and the numbered administrative levels) mean the same in every country, unlike the address keys of `jsonv2`; the answer of the contract gives them as `levels` (`name`, `site`, `locality`, `district`, `settlement`, `county`, `state`, `country`, `admin`; `site` is the place name below the commune, for a finer grouping). After an update from a version that asked for `jsonv2`, `wp media-helper geo places reset --all` forgets the cells so that they are asked for again in the new format. `wp media-helper geo places quality [--count=<n>] [--coordinates]` checks what the places found hold: how many have each level, which numbered administrative levels are there, what kind of object was found, and a few places chosen at random with their chain of levels (no coordinates unless asked).

## A range of dates and times

The *Date* filter is a day, as before. Ticking *Range of dates and times* shows the controls of a window: *From* (a date) and *To* (a date), each with an optional time. Without times the ends are whole days: a **range of dates** (8 to 12 October). With times it is
**a part of a day** (8 October from 09:00 to 17:30: both dates the same) or **a span across days** (8 October 22:00 to 9 October 06:00, which a night or a trip needs). Without a *To* date the window is the day of *From*. Two ends in the wrong order are swapped. A time includes its whole minute.

The panel lists the files whose date (the one the panel shows: name, embedded date or modification time) is in the window; a file dated by its day alone is counted at noon of that day. The window is kept for the post like a day, as one string: `2026-10-08`, `2026-10-08/2026-10-12`,
`2026-10-08T09:00/2026-10-08T17:30`, `2026-10-08T22:00/2026-10-09T06:00` (`wp_media_helper_date`). Unticking the box goes back to the day of *From*.

## The day chosen for a post

The day chosen in the *Date* filter is stored in the post's metadata (`wp_media_helper_date`) at once, by a request of its own (`wp_media_helper_post_date`), and not as an edit of the post: saving the post (a draft, an autosave) can then never write an older day back. The panel reads the day from the server when the editor opens and does not take it from the editor's copy of the post. Choosing today's date stores today like any other day. The key is declared protected (`is_protected_meta`): it does not appear in the *Custom Fields* box of the editor, whose form, loaded with an older day, would otherwise write it back at each save of the post.

## Long editing sessions

When the editor asks to log in again, the nonce held by the panel is no longer valid. A refused request (403) now asks the server for a new nonce (`wp_media_helper_nonce`, for a logged-in user who can edit posts) and is sent again once, so the panel keeps working without reloading the editor. If that fails too, the panel says so.

## Asset caching

Scripts and styles are enqueued with the plugin version plus the file's modification time
(`wp_media_helper_asset_version()`), so browsers load the new files after every update without clearing their cache.
