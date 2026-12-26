<!-- SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com> -->
<!-- SPDX-License-Identifier: GPL-3.0-or-later -->

# Slice 053: a filter that registers a file of the uploads on request

Status: **implemented** (unit tests with stand-ins; **never tried on a real site**). Asked for by slice 237 of `evlist/wp-otherguise` (the transfer of a section from testing to
production must give the same PDF: a photo added on testing exists on production, on the Nextcloud mounted in the uploads, but is not in the library, and has to be
registered before the posts that use it are imported).

## What it does

`apply_filters( 'wp_media_helper_register_file', 0, 'photos/a.jpg' )` gives the attachment of a file whose path is **relative to the uploads directory**:

- the attachment that already stands for the file (found by its path), else
- a new attachment made by `AttachmentRegistrar::register()`, the way the editor does (no file is copied, moved or created; the thumbnails come later), for the **active
  source that owns the file** (same confinement as the insertion in the editor: a file outside the uploads, outside every active source or in an excluded tree is refused);
- `0` when the file does not exist, escapes the uploads (`..`), belongs to no active source, or the registration fails. An id given by an earlier answer is kept.

The caller then sets the title, the caption, the alternative text and the date itself: this plugin only registers. No command is added (the filter is the interface; a
caller that needs a command makes it).

## Code

`MediaSource\FileRegistration` (the logic, with its collaborators passed as functions: tried without WordPress), `MediaSource\FileRegistrationFilter` (the wiring, registered by
`Admin\Bootstrap`). Tests: `FileRegistrationTest`.

## Never tried

On a real site: the real `AttachmentRegistrar` call, the real active sources, a Nextcloud mount.
