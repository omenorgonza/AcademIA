import AxeBuilder from '@axe-core/playwright';
import { expect, type Locator, type Page } from '@playwright/test';

export async function audit(page: Page) {
  const { violations } = await new AxeBuilder({ page }).analyze();
  const blocking = violations.filter(rule => rule.impact === 'serious' || rule.impact === 'critical');
  expect(blocking.map(rule => ({ id: rule.id, targets: rule.nodes.map(node => node.target) }))).toEqual([]);
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
}

export async function tabTo(page: Page, target: Locator, reverse = false) {
  await expect(target).toBeEnabled();
  const limit = await page.locator('button, input, select, textarea, a[href], [tabindex]').count() + 2;
  for (let i = 0; i < limit; i++) {
    if (await target.evaluate(element => element === document.activeElement)) break;
    await page.keyboard.press(reverse ? 'Shift+Tab' : 'Tab');
  }
  await expect(target).toBeFocused();
  await expect(target).toBeInViewport();
}

export async function activate(page: Page, button: Locator) {
  await tabTo(page, button);
  await page.keyboard.press('Enter');
}

export async function exitSession(page: Page) {
  await tabTo(page, page.getByRole('button', { name: 'Cerrar sesión' }), true);
  await page.keyboard.press('Enter');
  await expect(page.getByRole('heading', { level: 1, name: 'Aprender con un plan claro.' })).toBeFocused();
}
