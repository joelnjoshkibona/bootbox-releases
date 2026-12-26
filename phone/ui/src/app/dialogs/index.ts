/*
 * The open helpers, one set with the web's names (web/src/app/dialogs):
 *
 *   openForm('tasks.create', { prefill, lock, hide, disable, title, after })   a module's form, in its sheet
 *   openRecord('Tasks', uuid, tab?)                                           a record's page
 *   linkTo({ form, … }) · linkTo({ record, id, tab })                         the same as a link (?form= and ?open=)
 *   announceChange({ module, id, change }) · onChange(module, handler)        what is open refreshes after a save
 */
export { openForm, openPickForm, type FormContextInput, type PickForm } from '@/app/forms'
export { linkTo, openRecord, type LinkTarget } from '@/app/dialogs/linkTo'
export { announceChange, onChange, type Change, type ChangeKind } from '@/app/dialogs/changes'
