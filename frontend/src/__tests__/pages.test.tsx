import React from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { AuthProvider } from '@/contexts/AuthContext';
import { AppLayout } from '@/components/AppLayout';
import { DashboardPage } from '@/pages/DashboardPage';
import { ProductsPage } from '@/pages/ProductsPage';
import { ProductFormPage } from '@/pages/ProductFormPage';
import { PosPage } from '@/pages/PosPage';

function renderWithProviders(ui: React.ReactNode, initialEntries = ['/dashboard']) {
  const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={qc}>
      <AuthProvider>
        <MemoryRouter initialEntries={initialEntries}>{ui}</MemoryRouter>
      </AuthProvider>
    </QueryClientProvider>
  );
}

const AUTH_ME_MOCK = {
  ok: true,
  installed: true,
  authenticated: true,
  csrf_token: 'csrf-123',
  user: {
    id: 1,
    name: 'Shop Owner',
    username: 'admin',
    role_id: 1,
    role_name: 'Administrator',
    is_hub: true,
    location_name: '',
    support_branch: null,
  },
  permissions: ['products.view', 'products.create', 'products.edit', 'products.delete', 'pos.create', 'sales.credit'],
  shop: { shop_name: 'Sri Raani Dry Fruits Traders' },
  alerts: { low_stock: 2, negative_stock: 0, best_before: 0, total: 2, credit_sales: 0 },
  retail_hike_percent: 25,
};

describe('React UI Pages & Top Navbar', () => {
  afterEach(() => {
    cleanup();
    vi.restoreAllMocks();
  });

  it('renders AppLayout top brown dropdown navbar with all 10 groups and live menu search', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockImplementation(async (url: string) => {
        if (url.includes('/api/v1/auth/me')) {
          return { ok: true, status: 200, text: async () => JSON.stringify(AUTH_ME_MOCK) };
        }
        return {
          ok: true,
          status: 200,
          text: async () =>
            JSON.stringify({
              ok: true,
              data: {
                daily_only: false,
                stats: { today_sales: '1575.00', today_purchase: '2150.00', today_expenses: '1000.00', gross_profit: '650.00', net_profit: -350, total_customers: 2, total_suppliers: 2, low_stock: 2, negative_stock: 0, upi_today: '75.00', account_balance: '62925.00', customer_outstanding: '500.00', expiring_batches: 0 },
                weekly: [{ day: '2026-12-02', label: 'Wed 02 Dec', amount: 1575 }],
                mix: { retail: 1575, wholesale: 0 },
                top_products: [],
                recent_sales: [{ invoice_no: 'INV-2026-0001', sale_date: '2026-12-02', sale_type: 'retail', total: '1575.00', status: 'completed' }],
                recent_purchases: [],
                low_stock: [{ name: 'Pistachios', stock_qty: '800', min_stock: '1000' }],
                negative_stock: [],
                expiring: [],
              },
            }),
        };
      })
    );

    renderWithProviders(
      <Routes>
        <Route element={<AppLayout />}>
          <Route path="/dashboard" element={<DashboardPage />} />
        </Route>
      </Routes>
    );

    await waitFor(() => expect(screen.getByText('Today Sales')).toBeInTheDocument());
    expect(screen.getAllByText('Rs 1,575.00').length).toBeGreaterThanOrEqual(1);
    expect(screen.getByText('Pistachios')).toBeInTheDocument();
    expect(screen.getByText('Recent purchases')).toBeInTheDocument();
    expect(screen.getByText('Top selling items')).toBeInTheDocument();

    // All 10 top dropdown groups present
    for (const label of ['SALES', 'PURCHASE', 'INVENTORY', 'PARTIES', 'EXPENSES & ACCOUNTS', 'REPORTS', 'STAFF', 'BRANCHES', 'SETTINGS']) {
      expect(screen.getByRole('button', { name: label })).toBeInTheDocument();
    }

    // Live menu search works
    const searchInput = screen.getByPlaceholderText('Search menu...');
    fireEvent.change(searchInput, { target: { value: 'Barcode' } });
    expect(screen.getByText('Barcode Management')).toBeInTheDocument();
  });

  it('renders ProductsPage and auto-calculates Phase 16-19 retail price on purchase input', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockImplementation(async (url: string) => {
        if (url.includes('/api/v1/auth/me')) {
          return { ok: true, status: 200, text: async () => JSON.stringify(AUTH_ME_MOCK) };
        }
        return {
          ok: true,
          status: 200,
          text: async () =>
            JSON.stringify({
              ok: true,
              data: {
                products: [
                  { id: 1, name: 'Almonds', sku: 'ALM-001', barcode: '8900000000011', category_id: 1, category_name: 'Nuts', brand_id: 1, base_unit_id: 1, hsn_code: '0802', gst_percent: 5, purchase_price: 800, retail_price: 1000, wholesale_price: 900, mrp: 1000, min_stock: 1000, max_stock: 50000, stock_qty: 5000, label_discount_percent: 0, best_before: null, description: '', status: 1 },
                ],
                categories: [{ id: 1, name: 'Nuts' }],
                brands: [{ id: 1, name: 'Premium' }],
                units: [{ id: 1, name: 'Gram', symbol: 'g', conversion_to_base: 1 }],
                retail_hike_percent: 25,
                permissions: { create: true, edit: true, delete: true },
              },
            }),
        };
      })
    );

    renderWithProviders(
      <Routes>
        <Route path="/products" element={<ProductsPage />} />
        <Route path="/products/create" element={<ProductFormPage />} />
      </Routes>,
      ['/products']
    );
    await waitFor(() => expect(screen.getByText('Almonds')).toBeInTheDocument());

    fireEvent.click(screen.getByRole('link', { name: /New Product/i }));
    await waitFor(() => expect(screen.getByText('Basic details')).toBeInTheDocument());

    const purchaseInput = screen.getByText(/Purchase price \(incl\. GST\)/i).parentElement!.querySelector('input')!;
    fireEvent.change(purchaseInput, { target: { value: '1000' } });

    const retailInput = screen.getByText(/Retail price \(\+25% default\)/i).parentElement!.querySelector('input')! as HTMLInputElement;
    expect(retailInput.value).toBe('1250');
    const mrpInput = screen.getByText(/MRP \(= retail\)/i).parentElement!.querySelector('input')! as HTMLInputElement;
    expect(mrpInput.value).toBe('1250');
  });

  it('auto-recalculates pack unit Selling price when admin edits Retail price on Edit Product', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockImplementation(async (url: string) => {
        if (url.includes('/api/v1/auth/me')) {
          return { ok: true, status: 200, text: async () => JSON.stringify(AUTH_ME_MOCK) };
        }
        if (url.includes('/api/v1/products/1')) {
          return {
            ok: true,
            status: 200,
            text: async () =>
              JSON.stringify({
                ok: true,
                data: {
                  id: 1,
                  name: 'ALMOND',
                  base_unit_id: 2,
                  purchase_price: 1075,
                  retail_price: 1344,
                  retail_price_manual: 0,
                  wholesale_price: 1050,
                  unit_rows: [
                    { unit_id: 3, conversion_factor: 0.1, purchase_price: 107.5, selling_price: 134, barcode: '8900001000196', status: 1 },
                    { unit_id: 4, conversion_factor: 0.25, purchase_price: 268.75, selling_price: 331, barcode: '8900001000202', status: 1 },
                  ],
                },
              }),
          };
        }
        return {
          ok: true,
          status: 200,
          text: async () =>
            JSON.stringify({
              ok: true,
              data: {
                products: [],
                categories: [{ id: 1, name: 'Nuts' }],
                brands: [{ id: 1, name: 'Premium' }],
                units: [
                  { id: 2, name: 'Kilogram', symbol: 'kg', conversion_to_base: 1000 },
                  { id: 3, name: '100 Gram', symbol: '100g', conversion_to_base: 100 },
                  { id: 4, name: '250 Gram', symbol: '250g', conversion_to_base: 250 },
                ],
                retail_hike_percent: 25,
                permissions: { create: true, edit: true, delete: true },
              },
            }),
        };
      })
    );

    renderWithProviders(
      <Routes>
        <Route path="/products/:id/edit" element={<ProductFormPage />} />
      </Routes>,
      ['/products/1/edit']
    );

    await waitFor(() => expect(screen.getByDisplayValue('ALMOND')).toBeInTheDocument());
    await waitFor(() => expect(screen.getByDisplayValue('134')).toBeInTheDocument());

    const retailInput = screen.getByText(/Retail price \(\+25% default\)/i).parentElement!.querySelector('input')! as HTMLInputElement;
    fireEvent.change(retailInput, { target: { value: '1300' } });

    const mrpInput = screen.getByText(/MRP \(= retail\)/i).parentElement!.querySelector('input')! as HTMLInputElement;
    expect(mrpInput.value).toBe('1300');

    expect(screen.getByDisplayValue('130.00')).toBeInTheDocument();
    expect(screen.getByDisplayValue('320.00')).toBeInTheDocument();
  });

  it('renders PosPage, adds item to cart, and calculates cash balance to return', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockImplementation(async (url: string) => {
        if (url.includes('/api/v1/auth/me')) {
          return { ok: true, status: 200, text: async () => JSON.stringify(AUTH_ME_MOCK) };
        }
        return {
          ok: true,
          status: 200,
          text: async () =>
            JSON.stringify({
              ok: true,
              data: {
                bill_number_preview: 'INV/2026/00099',
                sale_type: 'retail',
                shop: { shop_name: 'Sri Raani Dry Fruits Traders' },
                gst_enabled: true,
                gst_inclusive: true,
                round_off: true,
                can_pay_later: true,
                customers: [],
                products: [
                  { id: 1, name: 'Almonds', gst_percent: 5, retail_price: 800, wholesale_price: 700, stock_qty: 5000, units: [{ unit_id: 1, symbol: 'kg', conversion_factor: 1000, selling_price: 800, is_base: 1 }] },
                ],
                units: [],
                categories: [],
                payment_methods: [{ code: 'cash', name: 'Cash', default_account_id: 1 }],
              },
            }),
        };
      })
    );

    renderWithProviders(<PosPage />, ['/pos']);
    await waitFor(() => expect(screen.getByText('# INV/2026/00099')).toBeInTheDocument());

    // Open the searchable product combobox on click and select Almonds
    const itemInput = screen.getByPlaceholderText('Search or scan item');
    fireEvent.click(itemInput);
    expect(screen.getByRole('listbox')).toBeInTheDocument();
    fireEvent.change(itemInput, { target: { value: 'Alm' } });
    fireEvent.mouseDown(screen.getByRole('option', { name: /Almonds/i }));
    expect(screen.getByText('Invoice total')).toBeInTheDocument();

    // Enter 1000 via the 3x4 Cash Settlement keypad -> Balance (return) should be 200.00
    fireEvent.click(screen.getByRole('button', { name: '1' }));
    fireEvent.click(screen.getByRole('button', { name: '0' }));
    fireEvent.click(screen.getByRole('button', { name: '0' }));
    fireEvent.click(screen.getByRole('button', { name: '0' }));
    expect(screen.getByText('Balance (return)')).toBeInTheDocument();
    expect(screen.getByText('200.00')).toBeInTheDocument();
  });
});
