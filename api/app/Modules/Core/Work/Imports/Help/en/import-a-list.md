---
id: import-a-list
title: Import a file into a list
module: Imports
screens: users, location, report-run, my-jobs
who: Users allowed to import into that list (Owners and Admins can)
related: export-a-list, act-on-many-rows
order: 2
---
**Import** reads a CSV or Excel file and adds its rows to a list, such as many users at once. Nothing is written until the last step, and the rows that cannot go in come back to you as a file to fix.

## Choose the file

1. On the list, tap **More** (⋯), then **Import from a file**. It only shows if you may import there.
2. Choose a CSV (UTF-8, comma or semicolon) or an Excel file. Excel's first sheet is read. A file can hold up to 10,000 rows and 10 MB; a bigger one is refused with its count, so split it.
3. No file yet? Tap **Template**. It has the list's columns (required ones are marked with *), an example row, and a second sheet with the choices each column takes.

From a location's Users tab, every row is added at that location: its column is not asked for.

## Match the columns

Each column of your file goes into one of the list's fields, or is not imported. Columns are matched by their names in any of the product's languages; change any that is wrong. A required field that no column fills stops you here. The next time you import a file with the same column names, it is matched the way you left it.

## Say what a value means

Some values name nothing, or more than one record: a branch spelled "Arusa", a role that does not exist. Each one is listed once, with how many rows have it. Pick what it means, or leave it, and those rows are wrong. A name that matches two records is never guessed.

## Check, then import

The check counts the new rows, those that already exist, and those that are wrong, with why. Nothing has been written yet. Choose:

- **If it exists**: skip it, or update it. An update writes the columns you matched, and a blank cell never clears a value. For users, an update changes the name and phone only, never a role.
- **If a row is wrong**: import nothing (one wrong row stops the whole file), or skip it and import the others.

Tap **Import**. It runs in the background and you get a notification when it is done. Its page counts what was imported and updated, and lists each row that did not go in, with why. **Download these rows** gives them back in your file's own columns plus a Why column: fix them and import that file.

> If creating or changing these records needs approval in your organization, the last button says **Request to import**. Your file is then one request, approved or rejected as a whole, and is imported once it is approved. A file that both adds records and updates existing ones may need two approvals, one after the other.

> New users are invited as **Add user** invites them: they get an email or a text with a link to set their password. An import never makes an owner.
