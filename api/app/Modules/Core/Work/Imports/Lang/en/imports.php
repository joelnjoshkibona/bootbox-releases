<?php

/** An import's words: what a file or a row is told when it cannot go in, and its template's sheets. */
return [
    'wrongType' => 'Choose a CSV or Excel file.',
    'tooBig' => 'The file is larger than :mb MB.',
    'empty' => 'The file has no rows under its header row.',
    'tooMany' => 'The file has :n rows; an import takes at most :limit. Split it into smaller files.',
    'gone' => 'This file is no longer kept. Choose it again.',
    'unmapped' => 'Choose a column for: :fields.',
    'nothingToAsk' => '{1} :n row is wrong, and you chose to import nothing then: there is nothing to ask for. Fix it in the file, or choose to skip it.|[2,*] :n rows are wrong, and you chose to import nothing then: there is nothing to ask for. Fix them in the file, or choose to skip them.',
    'rows' => '{1} :n row|[2,*] :n rows',
    'rowNew' => 'New · row :n',
    'rowChanged' => 'Changed · row :n',
    'unknown' => 'The :field ":value" does not exist. Choices: :names.',
    'unknownNone' => 'The :field ":value" does not exist.',
    'ambiguous' => 'The :field ":value" matches more than one: :names. Choose which on the Values step.',
    'matchesTwo' => 'More than one record has the :field ":value".',
    'exists' => 'Already exists (same :field): skipped, as asked.',
    'failedRow' => 'This row could not be saved.',
    'sheetRows' => 'Rows',
    'sheetChoices' => 'Choices',
    'templateName' => 'import template',
    'notImported' => 'not imported',
    'why' => 'Why',
    'row' => 'Row',
];
