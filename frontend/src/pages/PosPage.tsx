import React, { useEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import {
  ArrowLeft,
  Barcode,
  Boxes,
  Calculator,
  Check,
  CheckCircle2,
  ChevronDown,
  ChevronRight,
  Clock,
  CreditCard,
  Download,
  ExternalLink,
  Info,
  MessageCircle,
  Plus,
  PlusCircle,
  Printer,
  Store,
  X,
} from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { formatMoney } from '@/lib/pricing';

interface UnitOption {
  unit_id: number;
  unit_name?: string;
  symbol?: string;
  unit_symbol?: string;
  conversion_factor: number;
  selling_price: number;
  wholesale_price?: number;
  is_base?: number;
}

interface ProductOption {
  id: number;
  name: string;
  sku?: string | null;
  barcode?: string | null;
  category_id?: number | null;
  gst_percent: number;
  retail_price: number;
  wholesale_price: number;
  stock_qty: number;
  label_discount_percent?: number;
  units?: UnitOption[];
}

interface PosInitData {
  bill_number_preview: string;
  sale_type: 'retail' | 'wholesale';
  shop: { shop_name?: string; gstin?: string; phone?: string };
  shop_state?: string;
  gst_enabled: boolean;
  gst_inclusive: boolean;
  round_off: boolean;
  can_pay_later: boolean;
  customers: Array<{ id: number; name: string; phone: string; state_code?: string; reward_points?: number }>;
  products: ProductOption[];
  units: Array<{ id: number; name: string; symbol: string; conversion_to_base: number }>;
  categories: Array<{ id: number; name: string; label_discount_percent?: number; default_discount_percent?: number }>;
  payment_methods: Array<{ code: string; name: string; default_account_id?: number }>;
}

interface CartRow {
  key: string;
  search: string;
  product_id: number;
  product_name: string;
  category_id: number | null;
  unit_id: number;
  units: UnitOption[];
  quantity: number;
  unit_price: number;
  discount_percent: number;
  gst_percent: number;
  price_inclusive: boolean;
}

interface PaymentRow {
  payment_method: string;
  account_id: number;
  amount: string;
}

const LEGACY_ORIGIN = import.meta.env.DEV ? 'http://localhost:8088' : '';

const blankRow = (): CartRow => ({
  key: `row-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
  search: '',
  product_id: 0,
  product_name: '',
  category_id: null,
  unit_id: 0,
  units: [],
  quantity: 1,
  unit_price: 0,
  discount_percent: 0,
  gst_percent: 0,
  price_inclusive: false,
});

function localDateTimeNow(): string {
  const now = new Date();
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
}

interface ProductComboboxProps {
  value: string;
  selectedProductId: number;
  selectedProductName: string;
  products: ProductOption[];
  saleType: 'retail' | 'wholesale';
  onSearchChange: (val: string) => void;
  onSelect: (productId: number) => void;
}

function ProductCombobox({
  value,
  selectedProductId,
  selectedProductName,
  products,
  saleType,
  onSearchChange,
  onSelect,
}: ProductComboboxProps) {
  const [open, setOpen] = useState(false);
  const [highlightedIdx, setHighlightedIdx] = useState(0);
  const [dropdownStyle, setDropdownStyle] = useState<React.CSSProperties>({});
  const inputRef = useRef<HTMLInputElement>(null);
  const containerRef = useRef<HTMLDivElement>(null);
  const listRef = useRef<HTMLDivElement>(null);

  const query =
    selectedProductId > 0 && value === selectedProductName
      ? ''
      : value.trim().toLowerCase();

  const filteredProducts = useMemo(() => {
    if (!query) return products;
    return products.filter(
      (p) =>
        p.name.toLowerCase().includes(query) ||
        (p.sku ?? '').toLowerCase().includes(query) ||
        (p.barcode ?? '').toLowerCase().includes(query)
    );
  }, [products, query]);

  const updatePosition = () => {
    const el = inputRef.current;
    if (!el) return;
    const rect = el.getBoundingClientRect();
    const spaceBelow = window.innerHeight - rect.bottom;
    const openUpward = spaceBelow < 220 && rect.top > 240;
    setDropdownStyle({
      position: 'fixed',
      left: rect.left,
      width: Math.max(rect.width, 280),
      ...(openUpward
        ? { bottom: window.innerHeight - rect.top + 4 }
        : { top: rect.bottom + 4 }),
      zIndex: 9999,
    });
  };

  useEffect(() => {
    if (!open) return;
    updatePosition();
    const handleReposition = () => updatePosition();
    const handleOutsideClick = (e: MouseEvent) => {
      const target = e.target as Node;
      if (
        containerRef.current &&
        !containerRef.current.contains(target) &&
        (!listRef.current || !listRef.current.contains(target))
      ) {
        setOpen(false);
      }
    };
    window.addEventListener('resize', handleReposition);
    window.addEventListener('scroll', handleReposition, true);
    document.addEventListener('mousedown', handleOutsideClick);
    return () => {
      window.removeEventListener('resize', handleReposition);
      window.removeEventListener('scroll', handleReposition, true);
      document.removeEventListener('mousedown', handleOutsideClick);
    };
  }, [open]);

  useEffect(() => {
    setHighlightedIdx(0);
  }, [query, open]);

  const pickProduct = (productId: number) => {
    onSelect(productId);
    setOpen(false);
  };

  const handleKeyDown = (e: React.KeyboardEvent<HTMLInputElement>) => {
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      if (!open) {
        setOpen(true);
      } else if (filteredProducts.length > 0) {
        setHighlightedIdx((prev) => (prev + 1) % filteredProducts.length);
      }
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      if (open && filteredProducts.length > 0) {
        setHighlightedIdx((prev) => (prev - 1 + filteredProducts.length) % filteredProducts.length);
      }
    } else if (e.key === 'Enter') {
      if (!open && !query) return;
      e.preventDefault();
      const trimmed = value.trim().toLowerCase();
      const exactMatch = trimmed
        ? products.find(
            (p) =>
              (p.barcode ?? '').toLowerCase() === trimmed ||
              (p.sku ?? '').toLowerCase() === trimmed
          )
        : undefined;
      const target = exactMatch ?? filteredProducts[highlightedIdx] ?? filteredProducts[0];
      if (target) {
        pickProduct(target.id);
      }
    } else if (e.key === 'Escape') {
      setOpen(false);
    }
  };

  return (
    <div ref={containerRef} className="relative flex-1 min-w-0">
      <input
        ref={inputRef}
        type="text"
        role="combobox"
        aria-label="Search or scan item"
        aria-expanded={open}
        aria-autocomplete="list"
        value={value}
        onFocus={() => setOpen(true)}
        onClick={() => setOpen(true)}
        onChange={(e) => {
          onSearchChange(e.target.value);
          setOpen(true);
        }}
        onKeyDown={handleKeyDown}
        placeholder="Search or scan item"
        autoComplete="off"
        className="w-full h-8 pl-2.5 pr-7 text-xs rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 focus:outline-none focus:ring-1 focus:ring-[#8a4b18] focus:border-[#8a4b18]"
      />
      <button
        type="button"
        tabIndex={-1}
        aria-label="Toggle product dropdown"
        onMouseDown={(e) => {
          e.preventDefault();
          if (open) {
            setOpen(false);
          } else {
            inputRef.current?.focus();
            setOpen(true);
          }
        }}
        className="absolute right-1.5 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 cursor-pointer"
      >
        <ChevronDown className={`w-3.5 h-3.5 transition-transform ${open ? 'rotate-180' : ''}`} />
      </button>

      {open &&
        createPortal(
          <div
            ref={listRef}
            role="listbox"
            style={dropdownStyle}
            className="max-h-64 overflow-y-auto rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-800 shadow-lg text-xs"
          >
            {filteredProducts.length === 0 ? (
              <div className="px-3 py-2.5 text-gray-500 dark:text-gray-400">
                No matching products found
              </div>
            ) : (
              filteredProducts.map((p, i) => {
                const displayPrice =
                  saleType === 'wholesale' && Number(p.wholesale_price) > 0
                    ? p.wholesale_price
                    : p.retail_price;
                const isSelected = Number(p.id) === selectedProductId;
                const isHighlighted = i === highlightedIdx;
                return (
                  <button
                    key={p.id}
                    type="button"
                    role="option"
                    aria-selected={isSelected}
                    onMouseEnter={() => setHighlightedIdx(i)}
                    onMouseDown={(e) => {
                      e.preventDefault();
                      pickProduct(p.id);
                    }}
                    className={`w-full text-left px-3 py-2 flex items-center justify-between gap-2 cursor-pointer border-b border-gray-100 dark:border-gray-700/60 last:border-b-0 ${
                      isHighlighted
                        ? 'bg-[#fef3e7] dark:bg-gray-700 text-[#693813] dark:text-amber-200'
                        : isSelected
                          ? 'bg-gray-50 dark:bg-gray-700/50 font-semibold'
                          : 'hover:bg-gray-50 dark:hover:bg-gray-700/40'
                    }`}
                  >
                    <div className="min-w-0">
                      <div className="font-medium truncate">{p.name}</div>
                      {(p.sku || p.barcode) && (
                        <div className="text-[10px] text-gray-500 dark:text-gray-400 truncate">
                          {[p.sku ? `SKU: ${p.sku}` : '', p.barcode ? `Barcode: ${p.barcode}` : '']
                            .filter(Boolean)
                            .join(' • ')}
                        </div>
                      )}
                    </div>
                    <div className="text-right shrink-0">
                      <div className="font-semibold text-[#8a4b18] dark:text-amber-300">
                        ₹{displayPrice}
                      </div>
                      <div className="text-[10px] text-gray-400">
                        Stock: {p.stock_qty}
                      </div>
                    </div>
                  </button>
                );
              })
            )}
          </div>,
          document.body
        )}
    </div>
  );
}

export function PosPage() {
  const queryClient = useQueryClient();
  const params = useParams<{ id: string }>();
  const editSaleId = Number(params.id || 0);
  const isEdit = editSaleId > 0;
  const [searchParams, setSearchParams] = useSearchParams();
  const resumeId = Number(searchParams.get('resume') || 0);
  const loadSaleId = isEdit ? editSaleId : resumeId;
  const barcodeRef = useRef<HTMLInputElement>(null);
  const billIframeRef = useRef<HTMLIFrameElement>(null);
  const [resumedSaleId, setResumedSaleId] = useState<number>(0);
  const [editingInvoiceNo, setEditingInvoiceNo] = useState<string>('');
  const [showBillModal, setShowBillModal] = useState(false);
  const [waStatus, setWaStatus] = useState<{ message: string; waUrl?: string; pdfDownloadUrl?: string } | null>(null);

  const { data, isLoading } = useQuery({
    queryKey: ['pos', 'init'],
    queryFn: () => api.get<{ ok: boolean; data: PosInitData }>('/api/v1/pos/init'),
  });

  const init = data?.data;
  const products = init?.products ?? [];
  const customers = init?.customers ?? [];
  const categories = init?.categories ?? [];
  const paymentMethods = init?.payment_methods ?? [
    { code: 'cash', name: 'Cash', default_account_id: 1 },
    { code: 'upi', name: 'UPI', default_account_id: 1 },
    { code: 'card', name: 'Card', default_account_id: 1 },
  ];

  const [saleType, setSaleType] = useState<'retail' | 'wholesale'>('retail');
  const [gstApplicable, setGstApplicable] = useState(true);
  const [customerId, setCustomerId] = useState<number>(0);
  const [customerName, setCustomerName] = useState('');
  const [customerPhone, setCustomerPhone] = useState('');
  const [customerState, setCustomerState] = useState('');
  const [customerDropdownOpen, setCustomerDropdownOpen] = useState(false);
  const [saleDate, setSaleDate] = useState(localDateTimeNow());
  const [barcodeInput, setBarcodeInput] = useState('');
  const [showCatDiscount, setShowCatDiscount] = useState(false);
  const [selectedCategoryId, setSelectedCategoryId] = useState('');
  const [categoryDiscount, setCategoryDiscount] = useState('0');
  const [rows, setRows] = useState<CartRow[]>([blankRow()]);
  const [billDiscount, setBillDiscount] = useState('0');
  const [notes, setNotes] = useState('');
  const [payLater, setPayLater] = useState(false);
  const [payments, setPayments] = useState<PaymentRow[]>([
    { payment_method: 'cash', account_id: 1, amount: '' },
  ]);
  const [paymentManual, setPaymentManual] = useState(false);
  const [cashReceived, setCashReceived] = useState('');
  const [error, setError] = useState('');
  const [completedSale, setCompletedSale] = useState<{
    sale_id: number;
    invoice_no: string;
    customer_name?: string;
    customer_phone?: string;
    grand_total: number;
    hold: boolean;
    edited?: boolean;
    print_url: string;
  } | null>(null);

  useEffect(() => {
    if (!loadSaleId || !init || resumedSaleId === loadSaleId) return;
    let cancelled = false;
    api
      .get<{
        ok: boolean;
        data: {
          sale: {
            id: number;
            invoice_no?: string;
            sale_type?: string;
            sale_date?: string;
            customer_id?: number;
            customer_name?: string;
            customer_phone?: string;
            customer_state_code?: string;
            notes?: string;
            discount_amount?: number;
            gst_applicable?: number;
            payment_status?: string;
          };
          items: Array<{
            product_id: number;
            product_name?: string;
            unit_id?: number;
            quantity: number;
            unit_price: number;
            discount_percent?: number;
            gst_percent?: number;
            price_inclusive?: number;
          }>;
          payments?: Array<{
            payment_method: string;
            account_id?: number;
            amount: number;
          }>;
        };
      }>(`/api/v1/sales/${loadSaleId}`)
      .then((res) => {
        if (cancelled || !res.data?.sale) return;
        const s = res.data.sale;
        setResumedSaleId(s.id);
        setEditingInvoiceNo(s.invoice_no || '');
        setSaleType(s.sale_type === 'wholesale' ? 'wholesale' : 'retail');
        setGstApplicable(s.gst_applicable !== 0);
        setCustomerId(Number(s.customer_id || 0));
        setCustomerName(s.customer_name || '');
        setCustomerPhone(s.customer_phone || '');
        if (s.customer_state_code) {
          setCustomerState(s.customer_state_code);
        }
        if (s.sale_date) {
          setSaleDate(s.sale_date.replace(' ', 'T').slice(0, 16));
        }
        setNotes(s.notes || '');
        setBillDiscount(String(s.discount_amount ?? 0));
        if (isEdit) {
          const validPayments = (res.data.payments ?? []).filter(
            (pm) => ['cash', 'upi', 'card'].includes(pm.payment_method) && Number(pm.amount) > 0
          );
          if (validPayments.length > 0) {
            setPayLater(false);
            setPayments(
              validPayments.map((pm) => ({
                payment_method: pm.payment_method,
                account_id: Number(pm.account_id || 1),
                amount: String(pm.amount),
              }))
            );
            setPaymentManual(true);
          } else if (s.payment_status === 'unpaid') {
            setPayLater(true);
          }
        }
        if (res.data.items?.length) {
          setRows(
            res.data.items.map((it, idx) => {
              const p = products.find((pr) => pr.id === Number(it.product_id));
              const unitList = p?.units ?? [];
              return {
                key: `resume-${s.id}-${idx}-${Date.now()}`,
                search: it.product_name || p?.name || '',
                product_id: Number(it.product_id),
                product_name: it.product_name || p?.name || '',
                category_id: p?.category_id ?? null,
                unit_id: Number(it.unit_id || unitList[0]?.unit_id || 0),
                units: unitList,
                quantity: Number(it.quantity || 1),
                unit_price: Number(it.unit_price || 0),
                discount_percent: Number(it.discount_percent || 0),
                gst_percent: Number(it.gst_percent || 0),
                price_inclusive: Boolean(it.price_inclusive),
              };
            })
          );
        }
      })
      .catch(() => {
        if (!cancelled) setError(isEdit ? 'Could not load sale bill for editing.' : 'Could not load held bill.');
      });
    return () => {
      cancelled = true;
    };
  }, [loadSaleId, isEdit, init, resumedSaleId, products]);

  const matchingCustomers = useMemo(() => {
    const q = customerName.trim().toLowerCase();
    if (!q) return [];
    return customers
      .filter((c) => c.name.toLowerCase().includes(q) || (c.phone ?? '').includes(q))
      .slice(0, 6);
  }, [customers, customerName]);

  const activeItems = useMemo(() => rows.filter((r) => r.product_id > 0), [rows]);

  // Compute totals (matches PHP Sale::calculateTotals)
  const totals = useMemo(() => {
    let subtotal = 0;
    let lineDiscounts = 0;
    let taxable = 0;
    let gst = 0;
    let rawSum = 0;

    for (const item of activeItems) {
      const lineGross = item.quantity * item.unit_price;
      const disc = (lineGross * item.discount_percent) / 100;
      const net = Math.max(0, lineGross - disc);
      subtotal += lineGross;
      lineDiscounts += disc;

      if (gstApplicable && item.gst_percent > 0) {
        if (item.price_inclusive) {
          const base = net / (1 + item.gst_percent / 100);
          taxable += base;
          gst += net - base;
          rawSum += net;
        } else {
          const tax = (net * item.gst_percent) / 100;
          taxable += net;
          gst += tax;
          rawSum += net + tax;
        }
      } else {
        taxable += net;
        rawSum += net;
      }
    }

    const extraDisc = Math.max(0, Number(billDiscount || 0));
    const clampedRaw = Math.max(0, rawSum - extraDisc);
    const grandTotal =
      init?.round_off !== false ? Math.round(clampedRaw) : Math.round(clampedRaw * 100) / 100;
    const roundOff = Math.round((grandTotal - clampedRaw) * 100) / 100;
    const totalDiscount = lineDiscounts + extraDisc;

    return { subtotal, totalDiscount, taxable, gst, roundOff, grandTotal };
  }, [activeItems, billDiscount, gstApplicable, init?.round_off]);

  useEffect(() => {
    if (!paymentManual && !payLater) {
      setPayments((prev) => {
        if (prev.length === 0) {
          return [{ payment_method: 'cash', account_id: 1, amount: totals.grandTotal.toFixed(2) }];
        }
        const next = [...prev];
        next[0] = { ...next[0], amount: totals.grandTotal > 0 ? totals.grandTotal.toFixed(2) : '' };
        return next;
      });
    }
  }, [totals.grandTotal, paymentManual, payLater]);

  const buildRowForProduct = (product: ProductOption, matchedUnitId?: number): CartRow => {
    const unitList = product.units ?? [];
    const chosenUnit =
      (matchedUnitId ? unitList.find((u) => Number(u.unit_id) === matchedUnitId) : null) ??
      unitList.find((u) => Number(u.is_base) === 1) ??
      unitList[0];

    const unitId = Number(chosenUnit?.unit_id ?? 1);
    const basePrice =
      saleType === 'wholesale' && Number(product.wholesale_price) > 0
        ? Number(product.wholesale_price)
        : Number(product.retail_price);
    const unitPrice = chosenUnit
      ? Number(
          (saleType === 'wholesale' && Number(chosenUnit.wholesale_price ?? 0) > 0
            ? chosenUnit.wholesale_price
            : chosenUnit.selling_price) || basePrice
        )
      : basePrice;

    const cat = categories.find((c) => Number(c.id) === Number(product.category_id));
    const itemDisc = Number(product.label_discount_percent ?? 0);
    const catDisc = Number(cat?.label_discount_percent ?? cat?.default_discount_percent ?? 0);
    const gstRate = Number(product.gst_percent ?? 0);

    return {
      key: `${product.id}-${unitId}-${Date.now()}-${Math.random().toString(36).slice(2, 5)}`,
      search: product.name,
      product_id: product.id,
      product_name: product.name,
      category_id: product.category_id ?? null,
      unit_id: unitId,
      units: unitList,
      quantity: 1,
      unit_price: unitPrice,
      discount_percent: itemDisc > 0 ? itemDisc : catDisc,
      gst_percent: gstRate,
      price_inclusive: gstRate > 0,
    };
  };

  const selectProductInRow = (rowIndex: number, productId: number) => {
    const prod = products.find((p) => Number(p.id) === productId);
    if (!prod) {
      setRows((prev) => prev.map((r, i) => (i === rowIndex ? blankRow() : r)));
      return;
    }
    const built = buildRowForProduct(prod);
    setRows((prev) => prev.map((r, i) => (i === rowIndex ? { ...built, key: r.key } : r)));
  };

  const addOrIncrementProduct = (product: ProductOption, matchedUnitId?: number) => {
    setError('');
    setCompletedSale(null);
    const built = buildRowForProduct(product, matchedUnitId);
    setRows((prev) => {
      const existingIdx = prev.findIndex(
        (r) => r.product_id === built.product_id && r.unit_id === built.unit_id
      );
      if (existingIdx >= 0) {
        return prev.map((r, i) =>
          i === existingIdx ? { ...r, quantity: r.quantity + 1 } : r
        );
      }
      const emptyIdx = prev.findIndex((r) => r.product_id === 0);
      if (emptyIdx >= 0) {
        return prev.map((r, i) => (i === emptyIdx ? { ...built, key: r.key } : r));
      }
      return [...prev, built];
    });
  };

  const handleBarcodeScan = async (e: React.FormEvent) => {
    e.preventDefault();
    const code = barcodeInput.trim();
    if (!code) return;
    setError('');
    try {
      const res = await api.get<{ ok: boolean; item: { product_id: number; unit_id?: number } }>(
        `/api/v1/pos/barcode?q=${encodeURIComponent(code)}&sale_type=${saleType}`
      );
      const prod = products.find((p) => Number(p.id) === Number(res.item.product_id));
      if (prod) {
        addOrIncrementProduct(prod, res.item.unit_id ? Number(res.item.unit_id) : undefined);
      } else {
        setError('Scanned product was not found in active catalog.');
      }
      setBarcodeInput('');
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'Barcode not found.');
    }
  };

  const applyCategoryDiscount = () => {
    if (!selectedCategoryId) return;
    const disc = Math.max(0, Math.min(100, Number(categoryDiscount || 0)));
    setRows((prev) =>
      prev.map((row) =>
        String(row.category_id ?? '') === selectedCategoryId
          ? { ...row, discount_percent: disc }
          : row
      )
    );
  };

  const saveSaleMutation = useMutation({
    mutationFn: (hold: boolean) =>
      api.post<{
        ok: boolean;
        message: string;
        data: {
          sale_id: number;
          invoice_no: string;
          customer_name?: string;
          customer_phone?: string;
          grand_total: number;
          hold: boolean;
          edited?: boolean;
          print_url: string;
        };
      }>('/api/v1/pos/sales', {
        sale_id: isEdit ? 0 : resumedSaleId,
        edit_sale_id: isEdit ? editSaleId : 0,
        sale_type: saleType,
        gst_applicable: gstApplicable ? '1' : '0',
        customer_id: customerId,
        customer_name: customerName,
        customer_phone: customerPhone,
        sale_date: saleDate.replace('T', ' ') + ':00',
        bill_discount: billDiscount,
        notes,
        hold: isEdit ? false : hold,
        pay_later: payLater,
        items: activeItems.map((i) => ({
          product_id: i.product_id,
          unit_id: i.unit_id,
          quantity: i.quantity,
          unit_price: i.unit_price,
          discount_percent: i.discount_percent,
          gst_percent: String(i.gst_percent),
          price_inclusive: i.price_inclusive ? 1 : 0,
        })),
        payments: payLater
          ? []
          : payments.map((p) => ({
              payment_method: p.payment_method,
              account_id: p.account_id,
              amount: Number(p.amount || 0),
            })),
      }),
    onSuccess: (res) => {
      setError('');
      setWaStatus(null);
      setCompletedSale(res.data);
      if (!res.data.hold) {
        setShowBillModal(true);
      }
      if (!isEdit) {
        setRows([blankRow()]);
        setCustomerId(0);
        setCustomerName('');
        setCustomerPhone('');
        setCustomerState('');
        setBillDiscount('0');
        setNotes('');
        setCashReceived('');
        setPaymentManual(false);
        setPayLater(false);
        if (resumedSaleId) {
          setResumedSaleId(0);
          setSearchParams({}, { replace: true });
        }
      }
      void queryClient.invalidateQueries({ queryKey: ['pos', 'init'] });
      void queryClient.invalidateQueries({ queryKey: ['sales'] });
      void queryClient.invalidateQueries({ queryKey: ['hold-bills'] });
      void queryClient.invalidateQueries({ queryKey: ['dashboard'] });
      void queryClient.invalidateQueries({ queryKey: ['products'] });
      barcodeRef.current?.focus();
    },
    onError: (err) => {
      setError(err instanceof ApiError ? err.message : 'Could not save bill.');
    },
  });

  const whatsappSaleMutation = useMutation({
    mutationFn: (saleId: number) =>
      api.post<{ ok: boolean; mode?: 'cloud' | 'web'; wa_url?: string; pdf_download_url?: string; message?: string }>(
        `/api/v1/sales/${saleId}/whatsapp`
      ),
    onSuccess: (res) => {
      if (res.mode === 'web' && res.wa_url) {
        window.open(res.wa_url, '_blank', 'noopener,noreferrer');
      }
      setWaStatus({
        message: res.message || 'WhatsApp bill ready.',
        waUrl: res.mode === 'web' ? res.wa_url : undefined,
        pdfDownloadUrl: res.pdf_download_url,
      });
    },
    onError: (err) => {
      setWaStatus({
        message: err instanceof ApiError ? err.message : 'Could not send WhatsApp bill.',
      });
    },
  });

  const cashReceivedNum = Number(cashReceived || 0);
  const cashBalance = cashReceived !== '' ? cashReceivedNum - totals.grandTotal : null;
  const shopName = init?.shop?.shop_name || 'Sri Raani Dry Fruits Traders';
  const stateDisplay = (customerState || init?.shop_state || 'KA').toUpperCase();

  if (isLoading) {
    return (
      <div className="h-[520px] rounded-xl bg-white dark:bg-gray-800 border border-[#e6e8ee] dark:border-gray-700 animate-pulse" />
    );
  }

  return (
    <div className="space-y-3">
      {completedSale && (
        <div className="p-3.5 rounded-xl bg-emerald-50 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-800 flex flex-wrap items-center justify-between gap-3">
          <div className="flex items-center gap-2 text-emerald-800 dark:text-emerald-300 text-sm font-semibold">
            <CheckCircle2 className="w-5 h-5 shrink-0" />
            <span>
              {completedSale.edited ? 'Sale updated' : completedSale.hold ? 'Bill held' : 'Sale completed'}:{' '}
              <strong>{completedSale.invoice_no}</strong> ({formatMoney(completedSale.grand_total)})
            </span>
          </div>
          <div className="flex items-center gap-2">
            {completedSale.edited && (
              <Link
                to="/sales"
                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-emerald-300 dark:border-emerald-700 text-emerald-800 dark:text-emerald-200 hover:bg-emerald-100 dark:hover:bg-emerald-900/40 text-xs font-semibold"
              >
                <ArrowLeft className="w-3.5 h-3.5" />
                Back to Sales History
              </Link>
            )}
            {!completedSale.hold && (
              <>
                <button
                  type="button"
                  onClick={() => setShowBillModal(true)}
                  className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold cursor-pointer"
                >
                  <Printer className="w-3.5 h-3.5" />
                  View / Print Bill
                </button>
              </>
            )}
          </div>
        </div>
      )}

      {error && (
        <div className="p-3 rounded-xl bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-xs font-medium">
          {error}
        </div>
      )}

      {/* Unified Bill Entry Document Shell (1:1 with PHP .bill-entry-shell) */}
      <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 shadow-sm overflow-hidden">
        {/* Top Brown Shop Banner (.bill-entry-topbar) */}
        <div className="px-4 py-1.5 bg-gradient-to-r from-[#4b260d] to-[#8a4b18] text-[#fff8ef] text-xs flex items-center justify-between gap-3">
          <span className="inline-flex items-center gap-1.5 font-bold text-[#ffe0b8]">
            <Store className="w-3.5 h-3.5" />
            {shopName}
          </span>
          <span>
            {init?.shop?.gstin ? `GSTIN ${init.shop.gstin}` : gstApplicable ? 'GST bill' : 'Non-GST bill'}
          </span>
        </div>

        {/* 3-Column Document Header (.bill-entry-head) */}
        <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 grid grid-cols-1 md:grid-cols-[minmax(200px,1fr)_auto_minmax(220px,1fr)] items-center gap-3">
          {/* Left: SR Monogram */}
          <div className="flex items-center gap-2.5 min-w-0">
            <span className="w-9 h-9 rounded-[9px] brand-mark-gradient text-[#3b1f0a] text-[13px] font-extrabold tracking-wide inline-flex items-center justify-center shrink-0">
              SR
            </span>
            <div className="min-w-0">
              <strong className="block text-[16px] font-bold text-gray-900 dark:text-white leading-tight">
                {isEdit ? 'Edit Sale Bill' : 'Sale Bill'}
              </strong>
              <small className="block text-[11px] uppercase tracking-wider text-gray-500 dark:text-gray-400">
                {saleType === 'wholesale' ? 'WHOLESALE SALE' : 'RETAIL SALE'}
              </small>
            </div>
          </div>

          {/* Center: Bill Number */}
          <div className="text-left md:text-center whitespace-nowrap">
            <small className="block text-[11px] font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">
              {isEdit ? 'EDITING INVOICE' : 'SALE BILL'}
            </small>
            <strong className="block text-[19px] font-bold text-[#8a4b18] dark:text-[#f6d365] tracking-tight">
              # {(isEdit && editingInvoiceNo) || init?.bill_number_preview || 'INV/NEW'}
            </strong>
          </div>

          {/* Right: GST select, Retail/Wholesale toggle, Back to Sales */}
          <div className="flex items-center md:justify-end gap-2 flex-wrap">
            <select
              aria-label="GST billing"
              value={gstApplicable ? '1' : '0'}
              onChange={(e) => setGstApplicable(e.target.value === '1')}
              className="h-8 px-2.5 text-xs rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-800 dark:text-gray-100"
            >
              <option value="1">GST bill</option>
              <option value="0">Non-GST bill</option>
            </select>

            <div className="inline-flex rounded-md border border-[#d1d5db] dark:border-gray-600 overflow-hidden text-xs font-semibold">
              <button
                type="button"
                onClick={() => setSaleType('retail')}
                className={`h-8 px-3 cursor-pointer ${
                  saleType === 'retail'
                    ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-white shadow-inner ring-1 ring-inset ring-gray-400 dark:ring-gray-500'
                    : 'bg-gray-50 dark:bg-gray-800 text-gray-600 dark:text-gray-300 hover:bg-gray-100'
                }`}
              >
                Retail
              </button>
              <button
                type="button"
                onClick={() => setSaleType('wholesale')}
                className={`h-8 px-3 border-l border-[#d1d5db] dark:border-gray-600 cursor-pointer ${
                  saleType === 'wholesale'
                    ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-white shadow-inner ring-1 ring-inset ring-gray-400 dark:ring-gray-500'
                    : 'bg-gray-50 dark:bg-gray-800 text-gray-600 dark:text-gray-300 hover:bg-gray-100'
                }`}
              >
                Wholesale
              </button>
            </div>

            <Link
              to="/sales"
              className="h-8 px-3 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 hover:bg-gray-50 text-xs font-semibold text-gray-700 dark:text-gray-200 inline-flex items-center gap-1"
            >
              <ArrowLeft className="w-3.5 h-3.5" />
              Sales
            </Link>
          </div>
        </div>

        {/* 4-Column Party, Mobile, Date & State Strip (.bill-meta-grid) */}
        <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 bg-[#f8fafc] dark:bg-gray-900/40 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-[1.6fr_1fr_1fr_1fr] gap-3">
          <div className="relative">
            <label className="block text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">
              CUSTOMER / PARTY
            </label>
            <input
              type="text"
              value={customerName}
              onFocus={() => setCustomerDropdownOpen(true)}
              onBlur={() => setTimeout(() => setCustomerDropdownOpen(false), 150)}
              onChange={(e) => {
                setCustomerName(e.target.value);
                setCustomerId(0);
                setCustomerDropdownOpen(true);
              }}
              placeholder="Name or mobile number (blank = Cash Sales)"
              className="w-full h-9 px-3 text-sm rounded-md border border-[#e6e8ee] dark:border-gray-600 bg-white dark:bg-gray-700"
            />
            {customerDropdownOpen && matchingCustomers.length > 0 && (
              <div className="absolute left-0 top-full mt-1 w-full bg-white dark:bg-gray-800 border border-[#e6e8ee] dark:border-gray-700 rounded-lg shadow-lg z-30 py-1">
                {matchingCustomers.map((c) => (
                  <button
                    key={c.id}
                    type="button"
                    onMouseDown={() => {
                      setCustomerId(c.id);
                      setCustomerName(c.name);
                      setCustomerPhone(c.phone || '');
                      setCustomerState(c.state_code || '');
                      setCustomerDropdownOpen(false);
                    }}
                    className="w-full text-left px-3 py-1.5 text-xs hover:bg-[#fff3e0] dark:hover:bg-gray-700 flex justify-between cursor-pointer"
                  >
                    <span className="font-semibold">{c.name}</span>
                    <span className="text-gray-400">{c.phone}</span>
                  </button>
                ))}
              </div>
            )}
          </div>

          <div>
            <label className="block text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">
              MOBILE NUMBER
            </label>
            <input
              type="tel"
              value={customerPhone}
              onChange={(e) => setCustomerPhone(e.target.value)}
              placeholder="10-digit mobile number"
              className="w-full h-9 px-3 text-sm rounded-md border border-[#e6e8ee] dark:border-gray-600 bg-white dark:bg-gray-700"
            />
            <div className="text-xs text-gray-500 mt-1">
              {customerName.trim() ? customerName : 'Cash Sales'}
            </div>
          </div>

          <div>
            <label className="block text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">
              BILL DATE &amp; TIME
            </label>
            <input
              type="datetime-local"
              value={saleDate}
              onChange={(e) => setSaleDate(e.target.value)}
              className="w-full h-9 px-3 text-sm rounded-md border border-[#e6e8ee] dark:border-gray-600 bg-white dark:bg-gray-700"
            />
          </div>

          <div>
            <label className="block text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">
              STATE OF SUPPLY
            </label>
            <div className="h-9 px-3 rounded-md border border-dashed border-[#d1d5db] dark:border-gray-600 flex items-center text-sm font-semibold text-gray-800 dark:text-gray-100">
              {stateDisplay}
            </div>
          </div>
        </div>

        {/* Two-Column Bill Grid (.bill-grid: main left + 310px totals right) */}
        <div className="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_310px] items-stretch">
          {/* Left: Item Details */}
          <div className="min-w-0 flex flex-col border-b xl:border-b-0 xl:border-r border-[#e6e8ee] dark:border-gray-700">
            {/* Section Head */}
            <div className="min-h-[43px] px-3.5 py-2 border-b border-[#e6e8ee] dark:border-gray-700 flex items-center justify-between gap-2">
              <h6 className="text-[13px] font-bold uppercase tracking-wide text-gray-900 dark:text-white flex items-center gap-1.5">
                <Boxes className="w-4 h-4 text-gray-600 dark:text-gray-300" />
                ITEM DETAILS
              </h6>
              <div className="flex items-center gap-2">
                <Link
                  to="/products"
                  className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md border border-dashed border-[#8a4b18] bg-[#fff8ef] dark:bg-amber-950/30 text-[#693813] dark:text-[#f6d365] text-xs font-bold uppercase hover:bg-[#fff3e0] dark:hover:bg-amber-900/50"
                >
                  <PlusCircle className="w-3.5 h-3.5" /> NEW ITEM
                </Link>
                <button
                  type="button"
                  onClick={() => setRows((prev) => [...prev, blankRow()])}
                  className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md border border-dashed border-[#8a4b18] bg-[#fff8ef] dark:bg-amber-950/30 text-[#693813] dark:text-[#f6d365] text-xs font-bold uppercase hover:bg-[#fff3e0] dark:hover:bg-amber-900/50 cursor-pointer"
                >
                  <Plus className="w-3.5 h-3.5" /> ADD ROW
                </button>
              </div>
            </div>

            {/* Barcode Scanner Strip */}
            <div className="px-3.5 py-2.5 border-b border-[#e6e8ee] dark:border-gray-700 space-y-1">
              <form onSubmit={handleBarcodeScan} className="flex items-center gap-3 flex-wrap">
                <label className="text-xs font-bold text-gray-800 dark:text-gray-200 inline-flex items-center gap-1.5 whitespace-nowrap">
                  <Barcode className="w-4 h-4" />
                  Barcode scanner
                </label>
                <input
                  ref={barcodeRef}
                  type="text"
                  value={barcodeInput}
                  onChange={(e) => setBarcodeInput(e.target.value)}
                  placeholder="Scan or type barcode, then press Enter"
                  className="flex-1 min-w-[220px] max-w-md h-8 px-3 text-xs rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </form>
              <div className="text-[11px] text-gray-500">
                Click the barcode field once, then scan.
              </div>
            </div>

            {/* Collapsible Category-Wise Discount */}
            <div className="px-3.5 py-2 border-b border-[#e6e8ee] dark:border-gray-700">
              <button
                type="button"
                onClick={() => setShowCatDiscount((v) => !v)}
                className="inline-flex items-center gap-1 text-xs font-bold uppercase tracking-wide text-[#8a4b18] dark:text-[#f6d365] cursor-pointer"
              >
                {showCatDiscount ? <ChevronDown className="w-3.5 h-3.5" /> : <ChevronRight className="w-3.5 h-3.5" />}
                % CATEGORY-WISE DISCOUNT
              </button>
              {showCatDiscount && (
                <div className="mt-2 flex flex-wrap items-center gap-2 text-xs">
                  <select
                    value={selectedCategoryId}
                    onChange={(e) => {
                      setSelectedCategoryId(e.target.value);
                      const c = categories.find((x) => String(x.id) === e.target.value);
                      setCategoryDiscount(String(c?.label_discount_percent ?? c?.default_discount_percent ?? 0));
                    }}
                    className="h-8 px-2 rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700"
                  >
                    <option value="">Select category</option>
                    {categories.map((c) => (
                      <option key={c.id} value={String(c.id)}>{c.name}</option>
                    ))}
                  </select>
                  <input
                    type="number"
                    min="0"
                    max="100"
                    value={categoryDiscount}
                    onChange={(e) => setCategoryDiscount(e.target.value)}
                    className="w-16 h-8 px-2 rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700"
                  />
                  <span>%</span>
                  <button
                    type="button"
                    onClick={applyCategoryDiscount}
                    className="h-8 px-3 rounded bg-[#8a4b18] text-white font-semibold hover:bg-[#693813] cursor-pointer"
                  >
                    Apply
                  </button>
                </div>
              )}
            </div>

            {/* Item Entry Grid (pre-populated with editable row, 1:1 with PHP table) */}
            <div className="overflow-x-auto flex-1">
              <table className="w-full text-xs">
                <thead className="bg-[#f8fafc] dark:bg-gray-700/40 text-[11px] uppercase text-gray-500 dark:text-gray-400 border-b border-[#e6e8ee] dark:border-gray-700">
                  <tr>
                    <th className="text-center px-2 py-2 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                    <th className="text-left px-3 py-2 font-bold min-w-[200px]">ITEM</th>
                    <th className="text-center px-2 py-2 font-bold w-16">QTY</th>
                    <th className="text-right px-2 py-2 font-bold w-24">PRICE</th>
                    <th className="text-left px-2 py-2 font-bold w-24">UNIT</th>
                    <th className="text-right px-2 py-2 font-bold w-16">DISC %</th>
                    <th className="text-center px-2 py-2 font-bold w-16">GST%</th>
                    <th className="text-left px-2 py-2 font-bold w-24">MODE</th>
                    <th className="text-right px-3 py-2 font-bold w-24">AMOUNT</th>
                    <th className="w-9 px-2 py-2" />
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                  {rows.map((row, idx) => {
                    const lineGross = row.quantity * row.unit_price;
                    const net = Math.max(0, lineGross - (lineGross * row.discount_percent) / 100);
                    const amount =
                      gstApplicable && row.gst_percent > 0 && !row.price_inclusive
                        ? net + (net * row.gst_percent) / 100
                        : net;

                    const updateRow = (patch: Partial<CartRow>) =>
                      setRows((prev) => prev.map((r, i) => (i === idx ? { ...r, ...patch } : r)));

                    return (
                      <tr key={row.key} className="align-top">
                        <td className="px-2 py-3.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                        <td className="px-3 py-2">
                          <div className="flex items-center gap-1">
                            <ProductCombobox
                              value={row.search}
                              selectedProductId={row.product_id}
                              selectedProductName={row.product_name}
                              products={products}
                              saleType={saleType}
                              onSearchChange={(val) => updateRow({ search: val })}
                              onSelect={(productId) => selectProductInRow(idx, productId)}
                            />
                            <Link
                              to="/products"
                              title="Create new item"
                              className="h-8 w-8 rounded border border-[#d1d5db] dark:border-gray-600 inline-flex items-center justify-center hover:bg-gray-100 dark:hover:bg-gray-700 shrink-0"
                            >
                              <Plus className="w-3.5 h-3.5" />
                            </Link>
                          </div>
                        </td>

                        <td className="px-1.5 py-2">
                          <input
                            type="number"
                            min="0.01"
                            step="any"
                            value={row.quantity}
                            onChange={(e) => updateRow({ quantity: Math.max(0, Number(e.target.value)) })}
                            className="w-16 h-8 text-center px-1.5 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                          />
                        </td>

                        <td className="px-1.5 py-2">
                          <input
                            type="number"
                            min="0"
                            step="0.01"
                            value={row.unit_price}
                            onChange={(e) => updateRow({ unit_price: Math.max(0, Number(e.target.value)) })}
                            className="w-20 h-8 text-right px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                          />
                        </td>

                        <td className="px-1.5 py-2">
                          <select
                            value={row.unit_id || ''}
                            onChange={(e) => {
                              const uid = Number(e.target.value);
                              const u = row.units.find((x) => Number(x.unit_id) === uid);
                              updateRow({
                                unit_id: uid,
                                unit_price: u ? Number(u.selling_price) : row.unit_price,
                              });
                            }}
                            className="w-24 h-8 px-1.5 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                          >
                            {row.units.length > 0 ? (
                              row.units.map((u) => (
                                <option key={u.unit_id} value={u.unit_id}>
                                  {u.unit_symbol || u.symbol || u.unit_name || `Unit #${u.unit_id}`}
                                </option>
                              ))
                            ) : (
                              <option value="">—</option>
                            )}
                          </select>
                        </td>

                        <td className="px-1.5 py-2">
                          <input
                            type="number"
                            min="0"
                            max="100"
                            step="0.5"
                            value={row.discount_percent}
                            onChange={(e) =>
                              updateRow({ discount_percent: Math.max(0, Math.min(100, Number(e.target.value))) })
                            }
                            className="w-14 h-8 text-right px-1.5 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                          />
                        </td>

                        <td className="px-1.5 py-2 text-center">
                          <select
                            disabled={!gstApplicable}
                            value={row.gst_percent}
                            onChange={(e) => updateRow({ gst_percent: Number(e.target.value) })}
                            className="h-8 px-1 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 disabled:opacity-50"
                          >
                            {[0, 5, 12, 18, 28].map((r) => (
                              <option key={r} value={r}>{r}%</option>
                            ))}
                          </select>
                        </td>

                        <td className="px-1.5 py-2">
                          <select
                            disabled={!gstApplicable}
                            value={row.price_inclusive ? '1' : '0'}
                            onChange={(e) => updateRow({ price_inclusive: e.target.value === '1' })}
                            className="h-8 px-1.5 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 disabled:opacity-50"
                          >
                            <option value="0">Excl. GST</option>
                            <option value="1">Incl. GST</option>
                          </select>
                        </td>

                        <td className="px-3 py-3.5 text-right font-bold text-gray-900 dark:text-white whitespace-nowrap">
                          {amount.toFixed(2)}
                        </td>

                        <td className="px-2 py-2.5 text-center">
                          <button
                            type="button"
                            aria-label="Remove row"
                            onClick={() =>
                              setRows((prev) =>
                                prev.length > 1 ? prev.filter((_, i) => i !== idx) : [blankRow()]
                              )
                            }
                            className="w-7 h-7 rounded border border-red-300 text-red-600 hover:bg-red-50 inline-flex items-center justify-center cursor-pointer"
                          >
                            <X className="w-3.5 h-3.5" />
                          </button>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>

            {/* Info Strip (1:1 with PHP .bill-strip) */}
            <div className="px-3.5 py-2 border-t border-[#e6e8ee] dark:border-gray-700 bg-[#f8fafc] dark:bg-gray-900/30 text-xs text-gray-500 flex items-center gap-1.5">
              <Info className="w-3.5 h-3.5 shrink-0" />
              <span>
                Item discount is the automatic default. Category discount can be applied from the section above; any row can still be edited.
              </span>
            </div>

            {/* Terms & Conditions / Notes (1:1 with PHP .bill-terms) */}
            <div className="p-3.5 border-t border-[#e6e8ee] dark:border-gray-700">
              <label className="block text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1.5">
                TERMS &amp; CONDITIONS / NOTES
              </label>
              <textarea
                rows={2}
                maxLength={500}
                value={notes}
                onChange={(e) => setNotes(e.target.value)}
                placeholder="Delivery instructions or bill remarks"
                className="w-full px-3 py-2 text-xs rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 resize-y"
              />
            </div>
          </div>

          {/* Right: 3 Separate Cards + Stacked Actions (1:1 with PHP .bill-side) */}
          <div className="p-3.5 bg-[#f8fafc] dark:bg-gray-900/40 space-y-3">
            {/* Card 1: TOTALS */}
            <div className="bg-white dark:bg-gray-800 rounded-lg border border-[#e6e8ee] dark:border-gray-700 overflow-hidden">
              <div className="px-3.5 py-2.5 border-b border-[#e6e8ee] dark:border-gray-700 flex items-center justify-between">
                <Calculator className="w-4 h-4 text-gray-600 dark:text-gray-300" />
                <span className="text-xs font-bold uppercase tracking-wider text-gray-900 dark:text-white">
                  TOTALS
                </span>
              </div>

              <div className="p-3.5 space-y-2 text-xs">
                <div>
                  <label className="block text-[11px] font-bold uppercase tracking-wide text-gray-500 mb-1">
                    BILL DISCOUNT (AMOUNT)
                  </label>
                  <input
                    type="number"
                    min="0"
                    step="1"
                    value={billDiscount}
                    onChange={(e) => setBillDiscount(e.target.value)}
                    className="w-full h-9 px-3 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 text-sm"
                  />
                </div>

                <div className="space-y-1.5 pt-1 text-[13px]">
                  <div className="flex justify-between text-gray-600 dark:text-gray-300">
                    <span>Subtotal</span>
                    <span>{totals.subtotal.toFixed(2)}</span>
                  </div>
                  <div className="flex justify-between text-gray-600 dark:text-gray-300">
                    <span>Discount</span>
                    <span>{totals.totalDiscount.toFixed(2)}</span>
                  </div>
                  <div className="flex justify-between text-gray-600 dark:text-gray-300">
                    <span>Taxable</span>
                    <span>{totals.taxable.toFixed(2)}</span>
                  </div>
                  <div className="flex justify-between text-gray-600 dark:text-gray-300">
                    <span>GST</span>
                    <span>{totals.gst.toFixed(2)}</span>
                  </div>
                  <div className="flex justify-between text-gray-600 dark:text-gray-300">
                    <span>Round off</span>
                    <span>{totals.roundOff.toFixed(2)}</span>
                  </div>
                </div>

                <div className="pt-2.5 border-t border-dashed border-[#d1d5db] dark:border-gray-600 flex items-baseline justify-between">
                  <span className="text-sm font-bold text-gray-900 dark:text-white">Invoice total</span>
                  <strong className="text-2xl font-extrabold text-[#8a4b18] dark:text-[#f6d365]">
                    {totals.grandTotal.toFixed(2)}
                  </strong>
                </div>

                <p className="text-[11px] text-gray-500 dark:text-gray-400 leading-relaxed pt-1">
                  GST is calculated from each item&apos;s GST% and price mode. CGST/SGST or IGST is decided on save.
                </p>
              </div>
            </div>

            {/* Card 2: Pay Later Toggle + PAYMENT TYPE */}
            <div className="bg-white dark:bg-gray-800 rounded-lg border border-[#e6e8ee] dark:border-gray-700 p-3.5 space-y-3 text-xs">
              {init?.can_pay_later && (
                <div className="space-y-1">
                  <label className="flex items-center gap-2.5 cursor-pointer">
                    <button
                      type="button"
                      role="switch"
                      aria-checked={payLater}
                      onClick={() => setPayLater((v) => !v)}
                      className={`relative inline-flex h-5 w-9 shrink-0 rounded-full border transition-colors cursor-pointer ${
                        payLater ? 'bg-[#8a4b18] border-[#8a4b18]' : 'bg-gray-200 dark:bg-gray-700 border-gray-300 dark:border-gray-600'
                      }`}
                    >
                      <span
                        className={`inline-block h-4 w-4 rounded-full bg-white shadow transform transition-transform mt-[1px] ${
                          payLater ? 'translate-x-4' : 'translate-x-0.5'
                        }`}
                      />
                    </button>
                    <span className="text-xs font-semibold text-gray-900 dark:text-white">
                      Pay later (customer credit)
                    </span>
                  </label>
                  <p className="text-[11px] text-gray-500 dark:text-gray-400 leading-snug pl-11">
                    Choose an existing customer. No payment is recorded now and the full total is added to their balance.
                  </p>
                </div>
              )}

              {!payLater ? (
                <div className="space-y-2.5">
                  <div className="flex items-center justify-between pt-1 border-t border-[#e6e8ee] dark:border-gray-700">
                    <span className="font-bold uppercase tracking-wide text-gray-900 dark:text-white inline-flex items-center gap-1.5">
                      <CreditCard className="w-3.5 h-3.5" /> PAYMENT TYPE
                    </span>
                    <button
                      type="button"
                      onClick={() =>
                        setPayments((prev) => [...prev, { payment_method: 'upi', account_id: 2, amount: '' }])
                      }
                      className="text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline inline-flex items-center gap-0.5 cursor-pointer"
                    >
                      <Plus className="w-3.5 h-3.5" /> Add
                    </button>
                  </div>

                  <div className="grid grid-cols-[66px_1fr_72px_26px] gap-1 text-[10px] font-bold uppercase text-gray-500">
                    <span>METHOD</span>
                    <span>ACCOUNT</span>
                    <span className="text-right">AMOUNT</span>
                    <span />
                  </div>

                  <div className="space-y-1.5">
                    {payments.map((p, idx) => (
                      <div key={idx} className="grid grid-cols-[66px_1fr_72px_26px] gap-1 items-center">
                        <select
                          value={p.payment_method}
                          onChange={(e) => {
                            const m = e.target.value;
                            const acct = m === 'upi' ? 2 : m === 'card' ? 3 : 1;
                            setPayments((prev) =>
                              prev.map((row, i) => (i === idx ? { ...row, payment_method: m, account_id: acct } : row))
                            );
                          }}
                          className="h-8 px-1 text-[11px] rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        >
                          {paymentMethods.map((m) => (
                            <option key={m.code} value={m.code}>{m.name}</option>
                          ))}
                        </select>
                        <select
                          value={p.account_id}
                          onChange={(e) =>
                            setPayments((prev) =>
                              prev.map((row, i) => (i === idx ? { ...row, account_id: Number(e.target.value) } : row))
                            )
                          }
                          className="h-8 px-1 text-[11px] rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 truncate"
                        >
                          <option value={0}>None</option>
                          <option value={1}>Cash Counter</option>
                          <option value={2}>UPI Collections</option>
                          <option value={3}>HDFC Bank Current</option>
                        </select>
                        <input
                          type="number"
                          step="0.01"
                          min="0"
                          value={p.amount}
                          placeholder="0.00"
                          onChange={(e) => {
                            setPaymentManual(true);
                            setPayments((prev) =>
                              prev.map((row, i) => (i === idx ? { ...row, amount: e.target.value } : row))
                            );
                          }}
                          className="h-8 text-right px-1.5 text-xs rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 font-medium"
                        />
                        <button
                          type="button"
                          onClick={() =>
                            setPayments((prev) =>
                              prev.length > 1 ? prev.filter((_, i) => i !== idx) : [{ payment_method: 'cash', account_id: 1, amount: '' }]
                            )
                          }
                          className="w-[26px] h-8 rounded border border-red-300 text-red-600 hover:bg-red-50 inline-flex items-center justify-center cursor-pointer"
                          title="Remove payment"
                        >
                          <X className="w-3 h-3" />
                        </button>
                      </div>
                    ))}
                  </div>

                  <p className="text-[11px] text-gray-500">
                    Cash, UPI and Card only. No reference number needed.
                  </p>

                  <div className="flex items-center justify-between pt-1">
                    <span className="text-xs text-gray-600 dark:text-gray-300">
                      Paid:{' '}
                      <strong className="text-gray-900 dark:text-white">
                        {payments.reduce((s, p) => s + Number(p.amount || 0), 0).toFixed(2)}
                      </strong>
                    </span>
                    <button
                      type="button"
                      onClick={() => {
                        setPaymentManual(false);
                        setPayments((prev) => {
                          const next = [...prev];
                          next[0] = { ...next[0], amount: totals.grandTotal.toFixed(2) };
                          return next;
                        });
                      }}
                      className="px-2.5 py-1 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 hover:bg-gray-50 text-xs font-semibold cursor-pointer"
                    >
                      Fill total
                    </button>
                  </div>
                </div>
              ) : (
                <div className="p-2.5 rounded-lg bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300 text-[11px] flex items-center gap-1.5">
                  <Clock className="w-3.5 h-3.5 shrink-0" />
                  Pay-later bill: payment will be collected later and highlighted in notifications.
                </div>
              )}
            </div>

            {/* Card 3: CASH SETTLEMENT + 3x4 Numeric Keypad */}
            <div className="bg-white dark:bg-gray-800 rounded-lg border border-[#e6e8ee] dark:border-gray-700 p-3.5 space-y-2.5 text-xs">
              <div className="font-bold uppercase tracking-wide text-gray-900 dark:text-white flex items-center gap-1.5 pb-1.5 border-b border-[#e6e8ee] dark:border-gray-700">
                <Calculator className="w-3.5 h-3.5" /> CASH SETTLEMENT
              </div>

              <div className="flex justify-between text-[13px] text-gray-600 dark:text-gray-300">
                <span>Remaining Amount</span>
                <span>{totals.grandTotal.toFixed(2)}</span>
              </div>

              <div>
                <label className="block text-[11px] font-bold uppercase tracking-wide text-gray-500 mb-1">
                  RECEIVED
                </label>
                <input
                  type="number"
                  step="0.01"
                  min="0"
                  value={cashReceived}
                  onChange={(e) => setCashReceived(e.target.value)}
                  placeholder="0.00"
                  className="w-full h-9 text-right px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>

              <div className="flex items-baseline justify-between pt-1">
                <span className="text-sm font-bold text-gray-900 dark:text-white">Balance (return)</span>
                <strong
                  className={`text-xl font-extrabold ${
                    (cashBalance ?? -totals.grandTotal) >= 0
                      ? 'text-emerald-700 dark:text-emerald-400'
                      : 'text-red-600 dark:text-red-400'
                  }`}
                >
                  {(cashReceived !== '' ? cashBalance ?? 0 : -totals.grandTotal).toFixed(2)}
                </strong>
              </div>

              {/* 3x4 Numeric Keypad + Clear (1:1 with PHP .pos-calc-pad) */}
              <div className="grid grid-cols-3 gap-1.5 pt-1" aria-label="Cash calculator keypad">
                {['1', '2', '3', '4', '5', '6', '7', '8', '9', '.', '0', '←'].map((key) => (
                  <button
                    key={key}
                    type="button"
                    onClick={() => {
                      if (key === '←') {
                        setCashReceived((v) => v.slice(0, -1));
                      } else if (key === '.') {
                        setCashReceived((v) => (v.includes('.') ? v : v === '' ? '0.' : v + '.'));
                      } else {
                        setCashReceived((v) => v + key);
                      }
                    }}
                    className="h-9 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 hover:border-[#8a4b18] text-sm font-bold text-gray-800 dark:text-gray-100 cursor-pointer"
                  >
                    {key}
                  </button>
                ))}
                <button
                  type="button"
                  onClick={() => setCashReceived('')}
                  className="col-span-3 h-9 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 hover:border-[#8a4b18] text-xs font-bold text-gray-800 dark:text-gray-100 cursor-pointer"
                >
                  Clear
                </button>
              </div>

              <p className="text-[11px] text-gray-500">Enter the cash received from the customer.</p>
            </div>

            {/* Full-Width Stacked Action Buttons (1:1 with PHP .bill-actions) */}
            <div className="space-y-2 pt-1">
              <button
                type="button"
                disabled={activeItems.length === 0 || saveSaleMutation.isPending}
                onClick={() => saveSaleMutation.mutate(false)}
                className="w-full py-3 px-4 rounded-lg bg-[#8a4b18] hover:bg-[#693813] disabled:opacity-50 text-white text-base font-bold inline-flex items-center justify-center gap-2 shadow-sm cursor-pointer"
              >
                <Check className="w-5 h-5" />
                {saveSaleMutation.isPending ? 'Saving...' : isEdit ? 'Update Sale' : 'Complete Sale'}
              </button>
              {!isEdit && (
                <button
                  type="button"
                  disabled={activeItems.length === 0 || saveSaleMutation.isPending}
                  onClick={() => saveSaleMutation.mutate(true)}
                  className="w-full py-2.5 px-4 rounded-lg border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-50 text-gray-800 dark:text-gray-100 text-sm font-semibold inline-flex items-center justify-center gap-2 cursor-pointer"
                >
                  <Clock className="w-4 h-4" />
                  Hold Bill
                </button>
              )}
            </div>
          </div>
        </div>
      </div>

      {/* Auto-Generated POS Bill Preview Modal */}
      {showBillModal && completedSale && !completedSale.hold && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
          <div className="w-full max-w-2xl bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden flex flex-col max-h-[90vh]">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 flex flex-wrap items-center justify-between gap-2 bg-emerald-50/70 dark:bg-emerald-950/30">
              <div className="min-w-0">
                <div className="flex items-center gap-2 text-emerald-800 dark:text-emerald-300 font-bold text-sm">
                  <CheckCircle2 className="w-4 h-4 shrink-0" />
                  <span>
                    POS Bill Generated — {completedSale.invoice_no}
                  </span>
                </div>
                <div className="text-xs text-gray-600 dark:text-gray-300 mt-0.5">
                  Customer: <strong>{completedSale.customer_name || 'Cash Sales'}</strong>
                  {completedSale.customer_phone ? (
                    <>
                      {' · '}Phone: <strong>{completedSale.customer_phone}</strong>
                    </>
                  ) : null}
                  {' · '}Total: <strong>{formatMoney(completedSale.grand_total)}</strong>
                </div>
              </div>
              <div className="flex items-center gap-1.5 flex-wrap">
                <button
                  type="button"
                  onClick={() => {
                    try {
                      billIframeRef.current?.contentWindow?.focus();
                      billIframeRef.current?.contentWindow?.print();
                    } catch {
                      window.open(`${LEGACY_ORIGIN}/sales/${completedSale.sale_id}/print`, '_blank', 'noopener,noreferrer');
                    }
                  }}
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#8a4b18] hover:bg-[#693813] text-white text-xs font-semibold cursor-pointer"
                >
                  <Printer className="w-3.5 h-3.5" /> Print Bill
                </button>
                <button
                  type="button"
                  disabled={whatsappSaleMutation.isPending}
                  onClick={() => whatsappSaleMutation.mutate(completedSale.sale_id)}
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold disabled:opacity-50 cursor-pointer"
                >
                  <MessageCircle className="w-3.5 h-3.5" /> WhatsApp PDF
                </button>
                <a
                  href={`${LEGACY_ORIGIN}/sales/${completedSale.sale_id}/pdf?download=1`}
                  className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-[#d1d5db] dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 text-xs font-semibold"
                  title="Download PDF Bill"
                >
                  <Download className="w-3.5 h-3.5" /> PDF
                </a>
                <a
                  href={`${LEGACY_ORIGIN}/sales/${completedSale.sale_id}/print`}
                  target="_blank"
                  rel="noreferrer"
                  className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-[#d1d5db] dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 text-xs font-semibold"
                  title="Open print bill in new tab"
                >
                  <ExternalLink className="w-3.5 h-3.5" />
                </a>
                <button
                  type="button"
                  onClick={() => setShowBillModal(false)}
                  className="p-1.5 rounded-lg text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700 cursor-pointer"
                  aria-label="Close bill preview"
                >
                  <X className="w-4 h-4" />
                </button>
              </div>
            </div>
            {waStatus && (
              <div className="px-4 py-2 text-xs bg-emerald-50 dark:bg-emerald-900/20 text-emerald-800 dark:text-emerald-300 border-b border-emerald-200 dark:border-emerald-800 flex flex-wrap items-center justify-between gap-2">
                <span>{waStatus.message}</span>
                <div className="flex items-center gap-1.5 shrink-0">
                  {waStatus.pdfDownloadUrl && (
                    <a
                      href={waStatus.pdfDownloadUrl}
                      className="inline-flex items-center gap-1 px-2.5 py-1 rounded border border-emerald-600 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 dark:hover:bg-emerald-900/40 font-semibold"
                    >
                      <Download className="w-3 h-3" /> Download PDF
                    </a>
                  )}
                  {waStatus.waUrl && (
                    <a
                      href={waStatus.waUrl}
                      target="_blank"
                      rel="noreferrer"
                      className="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white font-semibold"
                    >
                      <MessageCircle className="w-3 h-3" /> Open WhatsApp
                    </a>
                  )}
                </div>
              </div>
            )}
            <div className="flex-1 bg-white overflow-hidden">
              <iframe
                ref={billIframeRef}
                title={`POS Bill ${completedSale.invoice_no}`}
                src={`${LEGACY_ORIGIN}/sales/${completedSale.sale_id}/print?embed=1`}
                className="w-full h-[65vh] border-0 bg-white"
              />
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
