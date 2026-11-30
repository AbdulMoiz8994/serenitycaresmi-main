import { test, expect } from '@playwright/test';
import { login } from '../helpers/auth';

test('guest pages and protected redirects', async ({ page }) => {
    test.setTimeout(90_000);
    const response = await page.goto('/signin');
    expect(response?.status()).toBe(200);
    await expect(page.locator('input[name="email"]')).toBeVisible();
    await expect(page.locator('input[name="password"]')).toBeVisible();
    await page.goto('/clients');
    await expect(page).toHaveURL(/\/signin$/);
    const health = await page.request.get('/up');
    expect(health.status()).toBe(200);
});

test('admin completes real local 2FA and core pages render with screenshots', async ({ page }) => {
    test.setTimeout(180_000);
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await login(page, 'admin');
    await expect(page).toHaveURL(/\/dashboard$/);

    const routes = [
        { path: '/dashboard', screenshot: 'playwright-results/phase3-dashboard.png' },
        { path: '/clients', screenshot: 'playwright-results/phase3-clients.png' },
        { path: '/caregivers', screenshot: 'playwright-results/phase3-caregivers.png' },
        { path: '/schedule', screenshot: 'playwright-results/phase3-schedule-evv.png' },
        { path: '/billing-claims-audit', screenshot: 'playwright-results/phase3-billing-claims.png' },
        { path: '/forms', screenshot: 'playwright-results/phase3-forms.png' },
        { path: '/payroll', screenshot: 'playwright-results/phase3-payroll.png' },
    ];

    for (const item of routes) {
        const response = await page.goto(item.path);
        expect(response?.status(), item.path).toBe(200);
        await expect(page).not.toHaveURL(/signin|two-factor/);
        await expect(page.locator('body')).not.toContainText(/Whoops, something went wrong|Internal Server Error/);
        await page.screenshot({ path: item.screenshot, fullPage: true });
    }

    // Client chart access
    await page.goto('/clients');
    const chartHref = await page.locator('a[href]').evaluateAll((links) =>
        links.map((link) => link.getAttribute('href')).find((href) => href && /\/clients\/\d+$/.test(href)) ?? null,
    );
    expect(chartHref, 'seeded client chart link').toBeTruthy();
    const chartResponse = await page.goto(chartHref!);
    expect(chartResponse?.status()).toBe(200);
    await expect(page.locator('body')).toContainText(/documents|demographics|overview/i);
    await page.screenshot({ path: 'playwright-results/phase3-client-chart.png', fullPage: true });
    expect(errors, 'unhandled JavaScript errors').toEqual([]);
});

test('super admin and staff role flows', async ({ browser }) => {
    test.setTimeout(120_000);

    // 1. Super Admin access verification
    const superContext = await browser.newContext({ storageState: 'playwright/.auth/superAdmin.json' });
    const superPage = await superContext.newPage();
    const superRoutes = ['/dashboard', '/clients', '/settings/global', '/staff', '/api-keys'];
    for (const route of superRoutes) {
        const res = await superPage.goto(route);
        expect(res?.status(), `superAdmin ${route}`).toBe(200);
    }
    await superPage.screenshot({ path: 'playwright-results/phase3-superadmin-settings.png', fullPage: true });
    await superContext.close();

    // 2. Staff access verification (allowed office operations)
    const staffContext = await browser.newContext({ storageState: 'playwright/.auth/staff.json' });
    const staffPage = await staffContext.newPage();
    const staffAllowed = ['/dashboard', '/clients', '/schedule', '/forms'];
    for (const route of staffAllowed) {
        const res = await staffPage.goto(route);
        expect(res?.status(), `staff ${route}`).toBe(200);
    }
    await staffPage.screenshot({ path: 'playwright-results/phase3-staff-dashboard.png', fullPage: true });

    // Staff boundary check (payroll requires elevated permissions)
    const payrollRes = await staffPage.goto('/payroll');
    expect(payrollRes?.status(), 'staff /payroll boundary').toBe(403);
    await staffContext.close();
});

test('caregiver cannot access office client records', async ({ page }) => {
    test.setTimeout(120_000);
    await login(page, 'employee');

    const unauthorizedRoutes = ['/clients', '/caregivers', '/billing-claims-audit', '/payroll', '/forms'];
    for (const route of unauthorizedRoutes) {
        const response = await page.goto(route);
        expect(response?.status(), `Caregiver access to ${route} must be denied with 403`).toBe(403);
    }

    await page.screenshot({ path: 'playwright-results/phase3-caregiver-denied-403.png', fullPage: true });
});
