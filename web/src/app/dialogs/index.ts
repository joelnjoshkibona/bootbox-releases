/*
 * The open helpers, one set with the phone's names:
 *
 *   openForm('tasks.create', { prefill, lock, hide, disable, title, after })   a module's form, on top of whatever is open
 *   openRecord('Tasks', uuid, tab?)                                           a record's page in a record dialog, on top
 *   linkTo({ form, … }) · linkTo({ record, id, tab })                         the same as a link (?form= and ?open=)
 *   announceChange({ module, id, change }) · onChange(module, handler)        what is open refreshes after a save
 */
export { openForm, openPickForm, type FormContextInput, type PickForm } from '@/app/forms'
export { openRecord } from '@/components/app/record-dialog/recordDialogs'
export { linkTo, type LinkTarget } from '@/app/dialogs/linkTo'
export { announceChange, onChange, type Change, type ChangeKind } from '@/app/dialogs/changes'
