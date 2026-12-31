import { expect, test } from '@playwright/test'
import { one } from './db'
import { OWNER, OWNER_STATE } from './env'
import { curtainOpen } from './curtain'
import { said } from './said'
import { onServer } from './server'

/*
 * Trash on the real app and API. A branch Amina deleted by mistake: she restores it in Trash, is asked whether to open
 * it, and Open shows the branch itself, where anything left to do with it is done. The branch is back in the database.
 */
const ORG = OWNER.org
const NAME = 'Mbeya Kiosk'

const kiosk = () => one<{ uuid: string; deleted_at: string | null }>(`select uuid, deleted_at from locations where name = '${NAME}'`)

test.use({ storageState: OWNER_STATE })

test('a restored record offers its own page, and Open shows it', async ({ page }) => {
  onServer(`
    App\\Modules\\Kernel\\Organizations\\Organizations\\CurrentOrganization::instance()->run($org->id, function () use ($org) {
      $like = App\\Modules\\Kernel\\Places\\Locations\\LocationsModel::query()->where('parent_id', $org->id)->firstOrFail();
      $kiosk = $like->replicate()->forceFill(['uuid' => (string) Illuminate\\Support\\Str::uuid(), 'name' => '${NAME}', 'code' => 'MBK-01']);
      $kiosk->save();
      $kiosk->delete();
    });
  `)
  expect(kiosk()?.deleted_at).toBeTruthy()

  await page.emulateMedia({ reducedMotion: 'reduce' })
  await page.goto(`/${ORG}/trash`)
  await curtainOpen(page)
  await page.getByRole('button', { name: `${said('trash.actionsFor')}${NAME}` }).click()
  await page.getByRole('menuitem', { name: said('trash.restore') }).click()

  const asked = page.getByTestId('app-dialog')
  await expect(asked).toContainText(`${NAME} is restored`)
  await expect(asked).toContainText(said('trash.openIt'))
  expect(kiosk()?.deleted_at).toBeNull()
  await expect(page.locator('main')).not.toContainText(NAME)

  await page.getByTestId('trash-open').click()
  await expect.poll(() => new URL(page.url()).pathname).toBe(`/${ORG}/locations`)
  expect(new URL(page.url()).searchParams.get('open')).toContain(kiosk()!.uuid)
  await expect(page.getByTestId('app-dialog')).toContainText(NAME)

  onServer(`App\\Modules\\Kernel\\Places\\Locations\\LocationsModel::withoutGlobalScopes()->where('name', '${NAME}')->forceDelete();`)
})
