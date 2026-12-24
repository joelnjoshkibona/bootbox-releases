---
id: upload-a-file-and-find-it-again
title: Upload a file and find it again
module: Media
screens: media
who: Users who can open Media; uploading needs the right to add files
related: find-records-in-a-list
order: 1
---
Media is the organization's file library: every picture, PDF and document uploaded in it, as cards with a small picture, the name, the size and the day. Forms and settings, such as the logo, pick their files from here.

::: shot route=media
1 = header input[aria-label^="Search"] || header button[aria-label^="Search"]  Search by file name
2 = main button[aria-label^="Filters"]  Filter by type, who uploaded it or size
3 = main button:text-is("Upload")  Add files
:::

## Upload files

1. Open **Media** from the menu (under **System**, then **Content**), then tap **Upload** ③. If you do not see the button, you may look at files but not add them.

::: shot route=media
> click main button:text-is("Upload")
> waitfor [data-testid=dialog-close]
1 = [aria-label^="Files: drop files"]  Drag files here, or browse for them
2 = [data-testid=dialog-close]  Close when you are done
:::

2. In **Upload files**, drag files into the box ①, paste an image, or tap **Browse** (on a phone, **Files**, or **Camera** to take a photo). You can add up to 10 files at a time, up to 25 MB each.
3. Each file is saved as soon as it is added and shows in the list in the window. Remove one you added by mistake with its **×**.
4. Tap **Done** ② to close the window. The new files are at the top of the library.

## Find a file again

1. Type part of the name in the search box at the top (① in the first picture). On a phone, tap the magnifier first.
2. Open **Filters** (②) to narrow by type (image, PDF, spreadsheet, document, video), by who uploaded it, or by size.
3. Use **Sort** to put the files in order of **Uploaded**, **Name** or **Size**.
4. Tap a file to open it. Images and PDFs show in the window; any file can be downloaded with **Download**.

Files cannot be deleted from this page.
