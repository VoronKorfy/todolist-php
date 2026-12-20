import { expect, test } from '@playwright/test';

test('list loads without PHP warnings and renders the shared theme', async ({ page }) => {
    await page.goto('/list.php');
    await expect(page.getByRole('navigation', { name: 'Main navigation' })).toBeVisible();
    await expect(page.getByRole('heading', { name: /Active Tasks/ })).toBeVisible();
    await expect(page.locator('body')).not.toContainText('Undefined array key');
    await expect(page.locator('body')).not.toContainText('Warning:');
    await expect(page.locator('body')).toHaveCSS('font-family', /Poppins/);
});

test('create, quick-update, edit, trash, restore, and permanently delete a task', async ({ page }) => {
    const title = `E2E Task ${Date.now()}`;
    const editedTitle = `${title} updated`;

    await page.goto('/index.php');
    await page.getByLabel(/Task Title/).fill(title);
    await page.getByLabel('Description (optional)').fill('Browser workflow test');
    await page.getByRole('button', { name: 'Save Task' }).click();
    await expect(page).toHaveURL(/list\.php/);

    let taskRow = page.locator('tr').filter({ hasText: title });
    await expect(taskRow).toBeVisible();
    await taskRow.locator('select[name="idStatus"]').selectOption({ label: 'In Progress' });
    await expect(page.getByText('Task status updated.')).toBeVisible();
    taskRow = page.locator('tr').filter({ hasText: title });
    await expect(taskRow.locator('select[name="idStatus"]')).toHaveValue(
        await taskRow.locator('select[name="idStatus"] option').filter({ hasText: 'In Progress' }).getAttribute('value')
    );

    await taskRow.getByRole('link', { name: 'Edit' }).click();
    await page.getByLabel(/Task Title/).fill(editedTitle);
    await page.getByRole('button', { name: 'Save Changes' }).click();
    await expect(page).toHaveURL(/list\.php/);
    taskRow = page.locator('tr').filter({ hasText: editedTitle });
    await expect(taskRow).toBeVisible();

    page.once('dialog', dialog => dialog.accept());
    await taskRow.getByRole('button', { name: 'Move to Trash' }).click();
    await expect(page.locator('tr').filter({ hasText: editedTitle })).toHaveCount(0);

    await page.goto('/list.php?view=trash');
    taskRow = page.locator('tr').filter({ hasText: editedTitle });
    await expect(taskRow).toBeVisible();
    await taskRow.getByRole('button', { name: 'Restore' }).click();
    await expect(page).toHaveURL(/list\.php/);
    taskRow = page.locator('tr').filter({ hasText: editedTitle });
    await expect(taskRow).toBeVisible();

    page.once('dialog', dialog => dialog.accept());
    await taskRow.getByRole('button', { name: 'Move to Trash' }).click();
    await page.goto('/list.php?view=trash');
    taskRow = page.locator('tr').filter({ hasText: editedTitle });
    page.once('dialog', dialog => dialog.accept());
    await taskRow.getByRole('button', { name: 'Delete Forever' }).click();
    await expect(page.locator('tr').filter({ hasText: editedTitle })).toHaveCount(0);
});

test('category and tag forms submit with CSRF and support deletion', async ({ page }) => {
    const suffix = Date.now();
    const category = `E2E Category ${suffix}`;
    const tag = `E2E Tag ${suffix}`;

    await page.goto('/settings.php');
    await page.getByLabel('New category name').fill(category);
    await page.locator('form').filter({ has: page.getByLabel('New category name') })
        .getByRole('button', { name: 'Add' }).click();
    await expect(page.locator(`input[aria-label="Category name"][value="${category}"]`)).toHaveCount(1);

    const categoryRow = page.locator('li.crud-row').filter({
        has: page.locator(`input[aria-label="Category name"][value="${category}"]`),
    });
    page.once('dialog', dialog => dialog.accept());
    await categoryRow.getByRole('button', { name: 'Delete' }).click();
    await expect(page.locator(`input[aria-label="Category name"][value="${category}"]`)).toHaveCount(0);

    await page.getByLabel('New tag name').fill(tag);
    await page.locator('form').filter({ has: page.getByLabel('New tag name') })
        .getByRole('button', { name: 'Add' }).click();
    await expect(page.locator(`form.tag-crud-form input[aria-label="Tag name"][value="${tag}"]`)).toHaveCount(1);

    const tagForm = page.locator('form.tag-crud-form').filter({
        has: page.locator(`input[aria-label="Tag name"][value="${tag}"]`),
    });
    page.once('dialog', dialog => dialog.accept());
    await tagForm.getByRole('button', { name: 'Delete' }).click();
    await expect(page.locator(`form.tag-crud-form input[aria-label="Tag name"][value="${tag}"]`)).toHaveCount(0);
});

test('dashboard charts are accessible and print mode hides navigation', async ({ page }) => {
    await page.goto('/dashboard.php');
    await expect(page.getByRole('heading', { name: 'Analytics & Productivity Dashboard' })).toBeVisible();
    await expect(page.locator('canvas[role="img"][aria-label]')).toHaveCount(5);
    await page.emulateMedia({ media: 'print' });
    await expect(page.locator('.navbar')).toHaveCSS('display', 'none');
    await expect(page.locator('.dashboard-tables')).toBeVisible();
});

test('task form fits a mobile viewport without page-level horizontal overflow', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/index.php');
    await expect(page.getByRole('heading', { name: 'Create a New Task' })).toBeVisible();
    const hasPageOverflow = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth);
    expect(hasPageOverflow).toBe(false);
    await expect(page.getByLabel(/Task Title/)).toBeVisible();
});
