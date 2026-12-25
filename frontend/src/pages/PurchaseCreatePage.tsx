import React, { useEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from 'react-router-dom';
import {
  ArrowLeft,
  Boxes,
  Calculator,
  CheckCircle2,
  ChevronDown,
  Coins,
  FileText,
  Info,
  Loader2,
  Plus,
  Save,
  Sparkles,
  Store,
  UserPlus,
  X,
} from 'lucide-react';
import { api, ApiError, getCsrfToken } from '@/lib/api';

interface SupplierOption {
  id: number;
  name: string;
  state_code?: string | null;
  gstin?: string | null;
}

interface ProductOption {
  id: number;
  name: string;
  sku?: string | null;
  barcode?: string | null;
  base_unit_id?: number;
  purchase_price: number;
  retail_price?: number;
  wholesale_price?: number;
  gst_percent: number;
  units?: Array<{
    unit_id: number;
    symbol?: string;
    unit_name?: string;
    purchase_price: number;
    is_base?: number;
  }>;
}

interface UnitOption {
  id: number;
  name: string;
  symbol?: string;
}

interface PurchaseInitData {
  next_number: string;
  shop?: { shop_name?: string; gstin?: string };
  suppliers: SupplierOption[];
  products: ProductOption[];
  units: UnitOption[];
  shop_state: string;
  gst_enabled: boolean;
  round_off?: boolean;
}

interface PurchaseRow {
  key: string;
  name: string;
  product_id: string;
  unit_id: string;
  quantity: string;
  unit_price: string;
  base_price: number;
  discount_percent: string;
  gst_percent: string;
  price_inclusive: '0' | '1';
  batch_no: string;
  expiry_date: string;
}

const LEGACY_ORIGIN = import.meta.env.DEV ? 'http://localhost:8088' : '';

function num(v: string | number | undefined): number {
  const n = parseFloat(String(v ?? '0'));
  return Number.isFinite(n) ? n : 0;
}

function round2(v: number): number {
  return Math.round((v || 0) * 100) / 100;
}

function roundBill(v: number): number {
  const cents = Math.round((v || 0) * 100);
  const rupees = Math.floor(cents / 100);
  const paise = cents - rupees * 100;
  return rupees + (paise >= 50 ? 1 : 0);
}

function stateFromGstin(gstin?: string | null): string {
  const clean = String(gstin ?? '').toUpperCase().replace(/[\s-]+/g, '');
  return /^\d{2}[A-Z]{5}/.test(clean) ? clean.slice(0, 2) : '';
}

function netFromDisplay(display: number, gst: number, inclusive: boolean): number {
  const value = Math.max(0, display);
  return inclusive && gst > -100 ? (value * 100) / (100 + gst) : value;
}

function displayFromNet(net: number, gst: number, inclusive: boolean): number {
  return Math.max(0, net) * (inclusive ? (100 + gst) / 100 : 1);
}

const emptyRow = (defaultUnitId = '1'): PurchaseRow => ({
  key: `prow-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
  name: '',
  product_id: '',
  unit_id: defaultUnitId,
  quantity: '1',
  unit_price: '0',
  base_price: 0,
  discount_percent: '0',
  gst_percent: '0',
  price_inclusive: '0',
  batch_no: '',
  expiry_date: '',
});

interface PurchaseItemComboboxProps {
  row: PurchaseRow;
  products: ProductOption[];
  isCreating: boolean;
  onNameChange: (val: string) => void;
  onSelectProduct: (product: ProductOption) => void;
  onQuickCreate: () => void;
}

function PurchaseItemCombobox({
  row,
  products,
  isCreating,
  onNameChange,
  onSelectProduct,
  onQuickCreate,
}: PurchaseItemComboboxProps) {
  const [open, setOpen] = useState(false);
  const [highlightedIdx, setHighlightedIdx] = useState(0);
  const [dropdownStyle, setDropdownStyle] = useState<React.CSSProperties>({});
  const inputRef = useRef<HTMLInputElement>(null);
  const containerRef = useRef<HTMLDivElement>(null);
  const listRef = useRef<HTMLDivElement>(null);

  const selectedProduct = row.product_id
    ? products.find((p) => String(p.id) === row.product_id)
    : undefined;
  const rawQuery = row.name.trim().toLowerCase();
  const filterQuery =
    selectedProduct && row.name.trim() === selectedProduct.name.trim() ? '' : rawQuery;

  const filteredProducts = useMemo(() => {
    if (!filterQuery) return products;
    return products.filter(
      (p) =>
        p.name.toLowerCase().includes(filterQuery) ||
        (p.sku ?? '').toLowerCase().includes(filterQuery) ||
        (p.barcode ?? '').toLowerCase().includes(filterQuery)
    );
  }, [products, filterQuery]);

  const exactNameMatch = rawQuery
    ? products.some((p) => p.name.trim().toLowerCase() === rawQuery)
    : false;
  const showQuickCreate = rawQuery.length > 0 && !exactNameMatch && !row.product_id;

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
  }, [filterQuery, open]);

  const handleKeyDown = (e: React.KeyboardEvent<HTMLInputElement>) => {
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      if (!open) setOpen(true);
      else if (filteredProducts.length > 0) {
        setHighlightedIdx((prev) => (prev + 1) % filteredProducts.length);
      }
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      if (open && filteredProducts.length > 0) {
        setHighlightedIdx((prev) => (prev - 1 + filteredProducts.length) % filteredProducts.length);
      }
    } else if (e.key === 'Enter' && open) {
      e.preventDefault();
      if (filteredProducts.length > 0) {
        onSelectProduct(filteredProducts[highlightedIdx] ?? filteredProducts[0]);
        setOpen(false);
      } else if (showQuickCreate) {
        setOpen(false);
        onQuickCreate();
      }
    } else if (e.key === 'Escape') {
      setOpen(false);
    }
  };

  return (
    <div ref={containerRef} className="relative">
      <div className="relative">
        <input
          ref={inputRef}
          type="text"
          required
          role="combobox"
          aria-expanded={open}
          aria-autocomplete="list"
          placeholder="Search existing or type new item"
          autoComplete="off"
          value={row.name}
          onFocus={() => setOpen(true)}
          onClick={() => setOpen(true)}
          onChange={(e) => {
            onNameChange(e.target.value);
            setOpen(true);
          }}
          onKeyDown={handleKeyDown}
          className="w-full h-8 pl-2.5 pr-7 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 focus:outline-none focus:ring-1 focus:ring-[#8a4b18] focus:border-[#8a4b18]"
        />
        <button
          type="button"
          tabIndex={-1}
          aria-label="Toggle item list"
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
      </div>

      {showQuickCreate && (
        <div className="mt-1 flex items-center justify-between gap-1 text-[11px] text-[#8a4b18] dark:text-amber-300">
          <span>New product — auto-created on save</span>
          <button
            type="button"
            disabled={isCreating}
            onClick={() => {
              setOpen(false);
              onQuickCreate();
            }}
            className="underline font-semibold hover:text-[#693813] dark:hover:text-amber-200 cursor-pointer disabled:opacity-50"
          >
            {isCreating ? 'Adding...' : '+ Add now'}
          </button>
        </div>
      )}

      {open &&
        createPortal(
          <div
            ref={listRef}
            role="listbox"
            style={dropdownStyle}
            className="max-h-60 overflow-y-auto bg-white dark:bg-gray-800 border border-[#d1d5db] dark:border-gray-600 rounded-md shadow-lg text-xs"
          >
            {filteredProducts.length === 0 && !showQuickCreate ? (
              <div className="px-3 py-2 text-gray-500 dark:text-gray-400">
                No existing products yet. Type a name to create a new product.
              </div>
            ) : (
              filteredProducts.map((p, i) => (
                <button
                  key={p.id}
                  type="button"
                  role="option"
                  aria-selected={String(p.id) === row.product_id}
                  onMouseEnter={() => setHighlightedIdx(i)}
                  onMouseDown={(e) => {
                    e.preventDefault();
                    onSelectProduct(p);
                    setOpen(false);
                  }}
                  className={`w-full text-left px-2.5 py-2 flex items-center justify-between gap-2 cursor-pointer border-b border-gray-100 dark:border-gray-700/60 last:border-b-0 ${
                    i === highlightedIdx
                      ? 'bg-[#fef3e7] dark:bg-gray-700 text-[#693813] dark:text-amber-200'
                      : 'hover:bg-amber-50 dark:hover:bg-gray-700/50'
                  }`}
                >
                  <span className="truncate font-medium">
                    {p.name}
                    {p.sku ? <span className="text-gray-400"> ({p.sku})</span> : null}
                  </span>
                  <span className="text-[11px] text-gray-500 dark:text-gray-400 whitespace-nowrap">
                    Rs {Number(p.purchase_price || 0).toFixed(2)}
                  </span>
                </button>
              ))
            )}
            {showQuickCreate && (
              <button
                type="button"
                onMouseDown={(e) => {
                  e.preventDefault();
                  setOpen(false);
                  onQuickCreate();
                }}
                className="w-full text-left px-2.5 py-2 bg-amber-50/80 dark:bg-amber-950/40 hover:bg-amber-100 dark:hover:bg-amber-900/50 text-[#8a4b18] dark:text-amber-300 font-semibold flex items-center gap-1.5 border-t border-[#e6e8ee] dark:border-gray-700 cursor-pointer"
              >
                <Plus className="w-3.5 h-3.5 shrink-0" />
                <span className="truncate">Add &ldquo;{row.name.trim()}&rdquo; as new product</span>
              </button>
            )}
          </div>,
          document.body
        )}
    </div>
  );
}

export function PurchaseCreatePage({ importFocus = false }: { importFocus?: boolean }) {
  const qc = useQueryClient();
  const navigate = useNavigate();
  const { id } = useParams<{ id: string }>();
  const editId = id ? Number(id) : 0;
  const isEdit = editId > 0;
  const fileInputRef = useRef<HTMLInputElement>(null);

  const [gstApplicable, setGstApplicable] = useState<'1' | '0'>('1');
  const [supplierId, setSupplierId] = useState('0');
  const [supplierBillNo, setSupplierBillNo] = useState('');
  const [purchaseDate, setPurchaseDate] = useState(new Date().toISOString().slice(0, 10));
  const [placeOfSupply, setPlaceOfSupply] = useState('');
  const [status, setStatus] = useState<'received' | 'draft'>('received');
  const [rows, setRows] = useState<PurchaseRow[]>([emptyRow()]);
  const [billDiscount, setBillDiscount] = useState('0');
  const [freight, setFreight] = useState('0');
  const [additionalCharges, setAdditionalCharges] = useState('0');
  const [notes, setNotes] = useState('');
  const [error, setError] = useState('');
  const [extractInfo, setExtractInfo] = useState('');
  const [extractWarnings, setExtractWarnings] = useState<string[]>([]);
  const [extractNeedsAiKey, setExtractNeedsAiKey] = useState(false);
  const [extracting, setExtracting] = useState(false);
  const [unmatchedSupplier, setUnmatchedSupplier] = useState<{
    name: string;
    gstin: string;
    phone: string;
    address: string;
    state: string;
    state_code: string;
  } | null>(null);
  const [addingSupplier, setAddingSupplier] = useState(false);
  const [creatingRowKey, setCreatingRowKey] = useState<string | null>(null);
  const [loadedEditId, setLoadedEditId] = useState(0);

  const { data: initRes, isLoading } = useQuery({
    queryKey: ['purchases', 'init'],
    queryFn: () => api.get<{ ok: boolean; data: PurchaseInitData }>('/api/v1/purchases/init'),
  });

  const { data: editRes, isLoading: isEditLoading } = useQuery({
    queryKey: ['purchases', 'detail', editId],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          purchase: {
            id: number;
            purchase_no: string;
            supplier_id?: number | null;
            supplier_bill_no?: string | null;
            purchase_date: string;
            place_of_supply?: string | null;
            status: 'draft' | 'received';
            gst_mode?: string;
            discount_amount?: number | string;
            freight?: number | string;
            additional_charges?: number | string;
            notes?: string | null;
          };
          items: Array<{
            id: number;
            product_id: number;
            product_name: string;
            unit_id?: number | null;
            quantity: number | string;
            unit_price: number | string;
            discount_percent?: number | string;
            cgst_rate?: number | string;
            sgst_rate?: number | string;
            igst_rate?: number | string;
            batch_no?: string | null;
            expiry_date?: string | null;
          }>;
        };
      }>(`/api/v1/purchases/${editId}`),
    enabled: isEdit,
  });

  const init = initRes?.data;
  const suppliers = init?.suppliers ?? [];
  const products = init?.products ?? [];
  const units = init?.units ?? [];
  const gstEnabled = init?.gst_enabled ?? true;
  const roundOffEnabled = init?.round_off ?? true;
  const shopName = init?.shop?.shop_name || 'Sri Raani Dry Fruits Traders';
  const shopGstin = init?.shop?.gstin || '';
  const shopState = init?.shop_state || '';
  const defaultUnitId = units[0] ? String(units[0].id) : '1';

  useEffect(() => {
    if (!isEdit && shopState && !placeOfSupply) {
      setPlaceOfSupply(shopState);
    }
  }, [isEdit, shopState, placeOfSupply]);

  useEffect(() => {
    if (!isEdit || !editRes?.data?.purchase || loadedEditId === editId) return;
    const p = editRes.data.purchase;
    const items = editRes.data.items ?? [];
    setSupplierId(String(p.supplier_id ?? 0));
    setSupplierBillNo(p.supplier_bill_no ?? '');
    setPurchaseDate((p.purchase_date ?? '').slice(0, 10) || new Date().toISOString().slice(0, 10));
    setPlaceOfSupply(p.place_of_supply ?? shopState ?? '');
    setStatus(p.status === 'draft' ? 'draft' : 'received');
    setGstApplicable(p.gst_mode === 'none' ? '0' : '1');
    setBillDiscount(String(p.discount_amount ?? 0));
    setFreight(String(p.freight ?? 0));
    setAdditionalCharges(String(p.additional_charges ?? 0));
    setNotes(p.notes ?? '');
    if (items.length > 0) {
      setRows(
        items.map((it, i) => {
          const gstSum = Math.round(
            num(it.igst_rate) > 0 ? num(it.igst_rate) : num(it.cgst_rate) + num(it.sgst_rate)
          );
          const gstStr = ['0', '5', '12', '18', '28'].includes(String(gstSum)) ? String(gstSum) : '0';
          const up = num(it.unit_price);
          return {
            key: `edit-row-${it.id}-${i}`,
            name: it.product_name ?? '',
            product_id: String(it.product_id ?? ''),
            unit_id: String(it.unit_id ?? defaultUnitId),
            quantity: String(num(it.quantity)),
            unit_price: up.toFixed(2),
            base_price: up,
            discount_percent: String(num(it.discount_percent)),
            gst_percent: gstStr,
            price_inclusive: '0',
            batch_no: it.batch_no ?? '',
            expiry_date: (it.expiry_date ?? '').slice(0, 10),
          };
        })
      );
    }
    setLoadedEditId(editId);
  }, [isEdit, editId, editRes, loadedEditId, shopState, defaultUnitId]);

  const isGstActive = gstEnabled && gstApplicable === '1';

  const handleSupplierChange = (nextId: string) => {
    setSupplierId(nextId);
    if (nextId !== '0' && nextId !== '') {
      const sup = suppliers.find((s) => String(s.id) === nextId);
      const st = sup?.state_code || stateFromGstin(sup?.gstin);
      if (st) {
        setPlaceOfSupply(st);
        return;
      }
    }
    setPlaceOfSupply(shopState);
  };

  const updateRow = (key: string, updater: (row: PurchaseRow) => PurchaseRow) => {
    setRows((prev) => prev.map((r) => (r.key === key ? updater(r) : r)));
  };

  const calcRow = (row: PurchaseRow) => {
    const qty = num(row.quantity);
    const price = num(row.unit_price);
    const disc = Math.min(100, Math.max(0, num(row.discount_percent)));
    const gstPct = isGstActive ? num(row.gst_percent) : 0;
    const inclusive = isGstActive && row.price_inclusive === '1';
    const gross = qty * price;
    const afterDisc = gross * (1 - disc / 100);
    let taxable = afterDisc;
    let tax = 0;
    if (gstPct > 0 && afterDisc > 0) {
      if (inclusive) {
        taxable = (afterDisc * 100) / (100 + gstPct);
        tax = afterDisc - taxable;
      } else {
        taxable = afterDisc;
        tax = (taxable * gstPct) / 100;
      }
    }
    return { taxable, tax, lineTotal: taxable + tax, gstPct };
  };

  const summary = useMemo(() => {
    let subtotal = 0;
    let taxTotal = 0;
    let totalQty = 0;
    let linesTotal = 0;
    for (const row of rows) {
      const c = calcRow(row);
      subtotal += c.taxable;
      taxTotal += c.tax;
      totalQty += Math.max(0, num(row.quantity));
      linesTotal += c.lineTotal;
    }
    const disc = num(billDiscount);
    const fr = num(freight);
    const ch = num(additionalCharges);
    const beforeRound = round2(Math.max(0, subtotal - Math.min(disc, subtotal)) + taxTotal + fr + ch);
    const rounded = roundBill(beforeRound);
    const roundOff = roundOffEnabled ? round2(rounded - beforeRound) : 0;
    const total = roundOffEnabled ? rounded : beforeRound;
    return { subtotal, taxTotal, totalQty, linesTotal, extra: fr + ch, roundOff, total };
  }, [rows, billDiscount, freight, additionalCharges, isGstActive, roundOffEnabled]);

  const createNewProductFromRow = async (row: PurchaseRow): Promise<ProductOption> => {
    const cleanName = row.name.trim();
    const gstPct = isGstActive ? num(row.gst_percent) : 0;
    const rawPrice = num(row.unit_price);
    const inclusivePurchasePrice =
      isGstActive && row.price_inclusive === '0' && gstPct > 0
        ? round2(rawPrice * (1 + gstPct / 100))
        : round2(rawPrice);

    const res = await api.post<{ ok: boolean; message: string; data: ProductOption }>('/api/v1/products', {
      name: cleanName,
      base_unit_id: Number(row.unit_id || defaultUnitId),
      purchase_price: inclusivePurchasePrice,
      gst_percent: gstPct,
      barcode_mode: 'auto',
      status: 1,
    });
    return res.data;
  };

  const handleQuickCreateInRow = async (row: PurchaseRow) => {
    const cleanName = row.name.trim();
    if (!cleanName || creatingRowKey) return;
    setError('');
    setCreatingRowKey(row.key);
    try {
      const created = await createNewProductFromRow(row);
      updateRow(row.key, (r) => ({
        ...r,
        product_id: String(created.id),
        name: created.name,
      }));
      void qc.invalidateQueries({ queryKey: ['purchases', 'init'] });
      void qc.invalidateQueries({ queryKey: ['products'] });
    } catch (e) {
      setError(e instanceof ApiError ? e.message : `Could not create item "${cleanName}".`);
    } finally {
      setCreatingRowKey(null);
    }
  };

  const saveMut = useMutation({
    mutationFn: async () => {
      const resolvedRows: Array<PurchaseRow & { resolved_product_id: number }> = [];
      const createdByName = new Map<string, number>();

      for (const row of rows) {
        const cleanName = row.name.trim();
        let pid = Number(row.product_id || 0);

        if (pid < 1 && cleanName !== '') {
          const lower = cleanName.toLowerCase();
          const existing = products.find((p) => p.name.trim().toLowerCase() === lower);
          if (existing) {
            pid = Number(existing.id);
          } else if (createdByName.has(lower)) {
            pid = createdByName.get(lower)!;
          } else {
            const created = await createNewProductFromRow(row);
            pid = Number(created.id);
            createdByName.set(lower, pid);
            updateRow(row.key, (r) => ({ ...r, product_id: String(pid), name: created.name }));
          }
        }

        if (pid > 0) {
          resolvedRows.push({ ...row, resolved_product_id: pid });
        }
      }

      const endpoint = isEdit ? `/api/v1/purchases/${editId}` : '/api/v1/purchases';
      return api.post<{ ok: boolean; message: string }>(endpoint, {
        supplier_id: Number(supplierId || 0),
        supplier_bill_no: supplierBillNo,
        purchase_date: purchaseDate,
        place_of_supply: placeOfSupply,
        status,
        gst_applicable: gstApplicable,
        bill_discount: num(billDiscount),
        freight: num(freight),
        additional_charges: num(additionalCharges),
        notes,
        items: resolvedRows.map((r) => ({
          product_id: r.resolved_product_id,
          unit_id: Number(r.unit_id || defaultUnitId),
          quantity: num(r.quantity),
          unit_price: num(r.unit_price),
          discount_percent: num(r.discount_percent),
          gst_percent: isGstActive ? num(r.gst_percent) : 0,
          price_inclusive: isGstActive && r.price_inclusive === '1' ? 1 : 0,
          batch_no: r.batch_no,
          expiry_date: r.expiry_date,
        })),
      });
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['purchases'] });
      void qc.invalidateQueries({ queryKey: ['stock'] });
      void qc.invalidateQueries({ queryKey: ['products'] });
      void qc.invalidateQueries({ queryKey: ['pos'] });
      navigate('/purchases');
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Purchase could not be saved.'),
  });

  // Ctrl+S shortcut
  useEffect(() => {
    const onKeyDown = (e: KeyboardEvent) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
        e.preventDefault();
        if (!saveMut.isPending) {
          setError('');
          saveMut.mutate();
        }
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [saveMut]);

  const handleCreateExtractedSupplier = async () => {
    if (!unmatchedSupplier || !unmatchedSupplier.name.trim() || addingSupplier) return;
    setAddingSupplier(true);
    setError('');
    try {
      const res = await api.post<{ ok: boolean; message: string; id: number }>('/api/v1/suppliers', {
        name: unmatchedSupplier.name.trim(),
        phone: unmatchedSupplier.phone,
        gstin: unmatchedSupplier.gstin,
        address: unmatchedSupplier.address,
        state: unmatchedSupplier.state,
        state_code: unmatchedSupplier.state_code,
        opening_balance: 0,
        status: 1,
      });
      await qc.invalidateQueries({ queryKey: ['purchases', 'init'] });
      await qc.invalidateQueries({ queryKey: ['suppliers'] });
      setSupplierId(String(res.id));
      if (unmatchedSupplier.state_code) {
        setPlaceOfSupply(unmatchedSupplier.state_code);
      }
      setUnmatchedSupplier(null);
      setExtractInfo(`Created & selected supplier "${unmatchedSupplier.name.trim()}".`);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Could not create supplier from bill.');
    } finally {
      setAddingSupplier(false);
    }
  };

  const handleExtractPreview = async () => {
    const input = fileInputRef.current;
    if (!input || !input.files || input.files.length === 0) {
      setError('Select a supplier bill file (PDF, image, CSV, or Excel) first.');
      return;
    }
    if (extracting) return;

    setError('');
    setExtractInfo('');
    setExtractWarnings([]);
    setExtractNeedsAiKey(false);
    setUnmatchedSupplier(null);
    setExtracting(true);

    try {
      const fd = new FormData();
      fd.append('bill_file', input.files[0]);
      const csrfToken =
        getCsrfToken() ||
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ||
        '';
      const headers: Record<string, string> = { Accept: 'application/json' };
      if (csrfToken) headers['X-CSRF-Token'] = csrfToken;

      const resp = await fetch(`${LEGACY_ORIGIN}/api/v1/purchases/extract-bill`, {
        method: 'POST',
        credentials: 'include',
        headers,
        body: fd,
      });
      const json = (await resp.json().catch(() => null)) as {
        ok?: boolean;
        needs_ai_key?: boolean;
        message?: string;
        data?: {
          source: string;
          matched_supplier_id: number;
          matched_supplier_name: string;
          supplier: {
            name: string;
            gstin: string;
            phone: string;
            address: string;
            state: string;
            state_code: string;
          };
          bill: {
            supplier_bill_no: string;
            purchase_date: string;
            gst_applicable: '0' | '1';
            bill_discount: number;
            freight: number;
            additional_charges: number;
            notes: string;
          };
          items: Array<{
            name: string;
            product_id: number;
            is_new_product: boolean;
            unit_id: number;
            quantity: number;
            unit_price: number;
            price_inclusive: '0' | '1';
            discount_percent: number;
            gst_percent: string;
            batch_no: string;
            expiry_date: string;
          }>;
          warnings: string[];
        };
      } | null;

      if (!resp.ok || !json?.ok || !json.data) {
        if (json?.needs_ai_key) {
          setExtractNeedsAiKey(true);
        }
        throw new Error(json?.message || `Bill extraction failed (HTTP ${resp.status}).`);
      }

      const d = json.data;
      if (d.matched_supplier_id > 0) {
        setSupplierId(String(d.matched_supplier_id));
      } else if (d.supplier?.name?.trim()) {
        setUnmatchedSupplier(d.supplier);
      }

      if (d.supplier?.state_code) {
        setPlaceOfSupply(d.supplier.state_code);
      } else if (d.supplier?.gstin) {
        const st = stateFromGstin(d.supplier.gstin);
        if (st) setPlaceOfSupply(st);
      }

      if (d.bill.supplier_bill_no) setSupplierBillNo(d.bill.supplier_bill_no);
      if (d.bill.purchase_date) setPurchaseDate(d.bill.purchase_date);
      if (d.bill.gst_applicable === '0' || d.bill.gst_applicable === '1') {
        setGstApplicable(d.bill.gst_applicable);
      }
      if (d.bill.bill_discount > 0) setBillDiscount(String(d.bill.bill_discount));
      if (d.bill.freight > 0) setFreight(String(d.bill.freight));
      if (d.bill.additional_charges > 0) setAdditionalCharges(String(d.bill.additional_charges));
      if (d.bill.notes && !notes.trim()) setNotes(d.bill.notes);

      if (d.items.length > 0) {
        setRows(
          d.items.map((it, idx) => {
            const gstNum = Number(it.gst_percent || 0);
            const incl = it.price_inclusive === '1';
            const displayPrice = num(it.unit_price);
            const baseNet = netFromDisplay(displayPrice, gstNum, incl);
            return {
              key: `ai-row-${Date.now()}-${idx}`,
              name: it.name,
              product_id: it.product_id > 0 ? String(it.product_id) : '',
              unit_id: String(it.unit_id || defaultUnitId),
              quantity: String(it.quantity),
              unit_price: displayPrice.toFixed(2),
              base_price: baseNet,
              discount_percent: String(it.discount_percent ?? 0),
              gst_percent: ['0', '5', '12', '18', '28'].includes(String(it.gst_percent))
                ? String(it.gst_percent)
                : '0',
              price_inclusive: incl ? '1' : '0',
              batch_no: it.batch_no || '',
              expiry_date: it.expiry_date || '',
            };
          })
        );
      }

      const newItemsCount = d.items.filter((i) => i.is_new_product).length;
      const newNote =
        newItemsCount > 0
          ? ` (${newItemsCount} new product(s) will be created automatically on Save Purchase)`
          : '';
      setExtractInfo(
        `Extracted ${d.items.length} item(s) from bill using ${d.source}${newNote}. Review the rows below and click Save Purchase.`
      );
      setExtractWarnings(d.warnings ?? []);
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Bill extraction failed.');
    } finally {
      setExtracting(false);
    }
  };

  if (isLoading || (isEdit && isEditLoading)) {
    return (
      <div className="h-[520px] rounded-xl bg-white dark:bg-gray-800 border border-[#e6e8ee] dark:border-gray-700 animate-pulse" />
    );
  }

  return (
    <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_10px_28px_rgba(15,23,42,0.08)] overflow-hidden">
      {/* Top Brown Shop Banner (1:1 with bill-entry-topbar) */}
      <div className="bg-[#5a2f0e] text-white px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-xs">
        <span className="inline-flex items-center gap-1.5 font-bold">
          <Store className="w-3.5 h-3.5 text-[#f6d365]" />
          {shopName}
        </span>
        <span className="inline-flex items-center gap-1.5 text-amber-100">
          <FileText className="w-3.5 h-3.5" />
          {!isGstActive ? 'Non-GST bill' : shopGstin ? `GSTIN ${shopGstin}` : 'GST bill'}
        </span>
      </div>

      {/* Bill Entry Head */}
      <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-2.5">
          <span className="w-9 h-9 rounded-lg bg-[#8a4b18] text-white font-extrabold text-sm flex items-center justify-center shadow-xs">
            SR
          </span>
          <div>
            <div className="text-sm font-bold text-gray-900 dark:text-white leading-tight">
              {importFocus ? 'Import Supplier Bill' : 'Purchase Bill'}
            </div>
            <div className="text-[11px] text-gray-500 dark:text-gray-400">
              {isEdit
                ? 'Edit purchase entry'
                : importFocus
                  ? 'Upload supplier bill (PDF, photo, CSV, or Excel), auto-extract with AI, and review before saving'
                  : 'New purchase entry'}
            </div>
          </div>
        </div>

        <div className="text-center">
          <div className="text-[10px] uppercase tracking-wider text-gray-500 dark:text-gray-400 font-semibold">
            Purchase
          </div>
          <div className="text-base font-extrabold text-gray-900 dark:text-white">
            # {isEdit ? (editRes?.data?.purchase?.purchase_no || `PUR #${editId}`) : (init?.next_number || 'PUR/NEW')}
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <select
            aria-label="GST billing"
            value={gstApplicable}
            onChange={(e) => setGstApplicable(e.target.value as '1' | '0')}
            className="h-8 px-2.5 text-xs rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
          >
            <option value="1">GST bill</option>
            <option value="0">Non-GST bill</option>
          </select>
          <span className="hidden md:inline-block px-2 py-1 rounded border border-gray-300 dark:border-gray-600 bg-gray-50 dark:bg-gray-700 text-[11px] font-medium text-gray-600 dark:text-gray-300">
            Ctrl+S to save
          </span>
          <Link
            to="/purchases"
            className="inline-flex items-center gap-1.5 h-8 px-3 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 hover:bg-gray-50 dark:hover:bg-gray-600 text-xs font-medium text-gray-700 dark:text-gray-200"
          >
            <ArrowLeft className="w-3.5 h-3.5" /> Purchase list
          </Link>
        </div>
      </div>

      {error && (
        <div className="mx-4 mt-3 p-3 rounded-lg bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-xs flex flex-wrap items-center justify-between gap-2">
          <span>{error}</span>
          {extractNeedsAiKey && (
            <Link
              to="/settings/ai"
              className="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-[#8a4b18] text-white font-semibold hover:bg-[#693813]"
            >
              <Sparkles className="w-3.5 h-3.5" /> Open Settings → AI Bill Reader
            </Link>
          )}
        </div>
      )}

      {extractInfo && (
        <div className="mx-4 mt-3 p-3 rounded-lg bg-emerald-50 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 text-xs space-y-1.5">
          <div className="flex items-center gap-1.5 font-semibold">
            <CheckCircle2 className="w-4 h-4 shrink-0 text-emerald-600" />
            <span>{extractInfo}</span>
          </div>
          {unmatchedSupplier && (
            <div className="flex flex-wrap items-center justify-between gap-2 pt-1.5 border-t border-emerald-200 dark:border-emerald-800/60">
              <span>
                Supplier on bill: <strong>{unmatchedSupplier.name}</strong>
                {unmatchedSupplier.gstin ? ` (GSTIN: ${unmatchedSupplier.gstin})` : ''} — not yet in Suppliers.
              </span>
              <button
                type="button"
                disabled={addingSupplier}
                onClick={handleCreateExtractedSupplier}
                className="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-[#0d6efd] hover:bg-[#0b5ed7] text-white font-semibold cursor-pointer disabled:opacity-60"
              >
                <UserPlus className="w-3.5 h-3.5" />
                {addingSupplier ? 'Adding...' : '+ Add & Select Supplier'}
              </button>
            </div>
          )}
          {extractWarnings.map((w, idx) => (
            <div key={idx} className="text-amber-700 dark:text-amber-300">
              Note: {w}
            </div>
          ))}
        </div>
      )}

      <form
        onSubmit={(e) => {
          e.preventDefault();
          setError('');
          saveMut.mutate();
        }}
      >
        {importFocus && (
          <div className="mx-4 mt-4 p-4 rounded-xl border-2 border-dashed border-[#0d6efd]/60 bg-blue-50/40 dark:bg-blue-950/20 space-y-2.5">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div className="flex items-center gap-2">
                <Sparkles className="w-4 h-4 text-[#0d6efd]" />
                <span className="text-sm font-bold text-gray-900 dark:text-white">
                  Upload Supplier Bill (PDF, Bill Photo, CSV, or Excel)
                </span>
              </div>
              <Link
                to="/settings/ai"
                className="text-xs font-medium text-[#0d6efd] hover:underline inline-flex items-center gap-1"
              >
                <Sparkles className="w-3.5 h-3.5" /> AI Bill Reader Settings
              </Link>
            </div>
            <div className="flex flex-wrap items-center gap-3">
              <input
                ref={fileInputRef}
                type="file"
                accept=".pdf,.jpg,.jpeg,.png,.webp,.csv,.xls,.xlsx,application/pdf,image/jpeg,image/png,image/webp,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                className="block flex-1 min-w-[240px] text-xs text-gray-700 dark:text-gray-200 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border file:border-gray-300 file:bg-white file:text-xs file:font-semibold hover:file:bg-gray-50"
              />
              <button
                type="button"
                disabled={extracting}
                onClick={() => void handleExtractPreview()}
                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] disabled:opacity-60 text-white text-xs font-bold shadow-xs cursor-pointer"
              >
                {extracting ? (
                  <>
                    <Loader2 className="w-4 h-4 animate-spin" />
                    Reading bill with AI...
                  </>
                ) : (
                  <>
                    <Sparkles className="w-4 h-4" />
                    Extract &amp; Auto-Fill with AI
                  </>
                )}
              </button>
            </div>
            <div className="text-[11px] text-gray-600 dark:text-gray-400">
              Supported: PDF, JPG, PNG, WebP, CSV, XLS, XLSX (up to 15 MB). Extracted supplier, GST, and line items populate the editable table below — verify and click <strong>Save Purchase</strong>.
            </div>
          </div>
        )}

        {/* 5-column Metadata Strip (bill-meta-grid) */}
        <div className="p-4 border-b border-[#e6e8ee] dark:border-gray-700 bg-gray-50/50 dark:bg-gray-800/40 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs">
          <div>
            <label className="block text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-1">
              Purchase party
            </label>
            <select
              value={supplierId}
              onChange={(e) => handleSupplierChange(e.target.value)}
              className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
            >
              <option value="0">Walk-in Supplier</option>
              {suppliers.map((s) => (
                <option key={s.id} value={String(s.id)}>
                  {s.name}
                </option>
              ))}
            </select>
          </div>

          <div>
            <label className="block text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-1">
              Supplier bill no.
            </label>
            <input
              type="text"
              maxLength={100}
              value={supplierBillNo}
              onChange={(e) => setSupplierBillNo(e.target.value)}
              placeholder="Supplier's own bill/invoice number"
              className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
            />
          </div>

          <div>
            <label className="block text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-1">
              Bill date
            </label>
            <input
              type="date"
              required
              value={purchaseDate}
              onChange={(e) => setPurchaseDate(e.target.value)}
              className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
            />
          </div>

          <div>
            <label className="block text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-1">
              State of supply
            </label>
            <input
              type="text"
              maxLength={10}
              value={placeOfSupply}
              onChange={(e) => setPlaceOfSupply(e.target.value)}
              placeholder="33"
              className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
            />
            <div className="text-[11px] text-gray-400 mt-0.5">
              Filled from the selected supplier&apos;s GSTIN state.
            </div>
          </div>

          <div>
            <label className="block text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-1">
              Bill status
            </label>
            <select
              value={status}
              onChange={(e) => setStatus(e.target.value as 'received' | 'draft')}
              className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
            >
              <option value="received">Received</option>
              <option value="draft">Draft</option>
            </select>
          </div>
        </div>

        {/* Main 2-column Bill Grid */}
        <div className="p-4 grid grid-cols-1 xl:grid-cols-12 gap-4 items-start">
          {/* Left Main (9 cols) */}
          <div className="xl:col-span-9 space-y-3">
            {/* Section Head */}
            <div className="flex items-center justify-between gap-2">
              <h6 className="text-xs font-bold uppercase tracking-wide text-gray-700 dark:text-gray-200 inline-flex items-center gap-1.5">
                <Boxes className="w-4 h-4 text-[#8a4b18]" /> Item details
              </h6>
              <button
                type="button"
                onClick={() => setRows((prev) => [...prev, emptyRow(defaultUnitId)])}
                className="inline-flex items-center gap-1 px-3 py-1 rounded-md border border-dashed border-[#8a4b18] text-[#8a4b18] dark:text-[#f6d365] hover:bg-amber-50 dark:hover:bg-amber-950/30 text-xs font-semibold cursor-pointer"
              >
                <Plus className="w-3.5 h-3.5" /> Add row
              </button>
            </div>

            {/* 10-column Items Table */}
            <div className="border border-[#e6e8ee] dark:border-gray-700 rounded-lg overflow-x-auto">
              <table className="w-full text-xs">
                <thead className="bg-gray-50 dark:bg-gray-700/40 text-[11px] uppercase text-gray-500 border-b border-[#e6e8ee] dark:border-gray-700">
                  <tr>
                    <th className="text-center px-2 py-2 font-semibold w-11">S.No</th>
                    <th className="text-left px-2.5 py-2 font-semibold min-w-[230px]">Item</th>
                    <th className="text-right px-1.5 py-2 font-semibold w-16">Qty</th>
                    <th className="text-right px-1.5 py-2 font-semibold w-24">Price</th>
                    <th className="text-left px-1.5 py-2 font-semibold w-24">Unit</th>
                    <th className="text-right px-1.5 py-2 font-semibold w-16">Disc%</th>
                    <th className="text-left px-1.5 py-2 font-semibold w-20">GST%</th>
                    <th className="text-left px-1.5 py-2 font-semibold w-24">Mode</th>
                    <th className="text-right px-2 py-2 font-semibold w-24">Amount</th>
                    <th className="w-9 px-1 py-2" />
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                  {rows.map((row, idx) => {
                    const calc = calcRow(row);

                    return (
                      <tr key={row.key} className="align-top">
                        <td className="px-2 py-3.5 text-center font-semibold text-gray-500 dark:text-gray-400 tabular-nums">
                          {idx + 1}
                        </td>
                        <td className="px-2.5 py-2">
                          <PurchaseItemCombobox
                            row={row}
                            products={products}
                            isCreating={creatingRowKey === row.key}
                            onNameChange={(val) =>
                              updateRow(row.key, (r) => ({
                                ...r,
                                name: val,
                                product_id: '',
                              }))
                            }
                            onSelectProduct={(p) => {
                              const baseU =
                                p.units?.find((u) => Number(u.is_base) === 1) ?? p.units?.[0];
                              const price = Number(baseU?.purchase_price ?? p.purchase_price ?? 0);
                              const gst = Number(p.gst_percent ?? 0);
                              const gstStr = ['0', '5', '12', '18', '28'].includes(String(gst))
                                ? String(gst)
                                : '0';
                              updateRow(row.key, (r) => ({
                                ...r,
                                product_id: String(p.id),
                                name: p.name,
                                unit_id: String(baseU?.unit_id ?? p.base_unit_id ?? defaultUnitId),
                                unit_price: price.toFixed(2),
                                base_price: netFromDisplay(
                                  price,
                                  isGstActive ? num(gstStr) : 0,
                                  isGstActive && r.price_inclusive === '1'
                                ),
                                gst_percent: gstStr,
                              }));
                            }}
                            onQuickCreate={() => void handleQuickCreateInRow(row)}
                          />
                          {/* Subfields: Batch no. & Best before */}
                          <div className="grid grid-cols-2 gap-1.5 mt-1.5">
                            <input
                              type="text"
                              placeholder="Batch no."
                              value={row.batch_no}
                              onChange={(e) =>
                                updateRow(row.key, (r) => ({ ...r, batch_no: e.target.value }))
                              }
                              className="h-7 px-2 text-[11px] rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                            />
                            <input
                              type="date"
                              aria-label="Best before"
                              value={row.expiry_date}
                              onChange={(e) =>
                                updateRow(row.key, (r) => ({ ...r, expiry_date: e.target.value }))
                              }
                              className="h-7 px-1.5 text-[11px] rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                            />
                          </div>
                        </td>

                        <td className="px-1.5 py-2">
                          <input
                            type="number"
                            step="0.0001"
                            min="0.0001"
                            required
                            value={row.quantity}
                            onChange={(e) =>
                              updateRow(row.key, (r) => ({ ...r, quantity: e.target.value }))
                            }
                            className="w-full h-8 px-1.5 text-right rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                          />
                        </td>

                        <td className="px-1.5 py-2">
                          <input
                            type="number"
                            step="0.01"
                            min="0"
                            required
                            value={row.unit_price}
                            onChange={(e) => {
                              const nextPrice = e.target.value;
                              updateRow(row.key, (r) => ({
                                ...r,
                                unit_price: nextPrice,
                                base_price: netFromDisplay(
                                  num(nextPrice),
                                  isGstActive ? num(r.gst_percent) : 0,
                                  isGstActive && r.price_inclusive === '1'
                                ),
                              }));
                            }}
                            className="w-full h-8 px-1.5 text-right rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                          />
                        </td>

                        <td className="px-1.5 py-2">
                          <select
                            value={row.unit_id}
                            onChange={(e) =>
                              updateRow(row.key, (r) => ({ ...r, unit_id: e.target.value }))
                            }
                            className="w-full h-8 px-1.5 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                          >
                            {units.map((u) => (
                              <option key={u.id} value={String(u.id)}>
                                {u.name}
                              </option>
                            ))}
                          </select>
                        </td>

                        <td className="px-1.5 py-2">
                          <input
                            type="number"
                            step="0.01"
                            min="0"
                            max="100"
                            value={row.discount_percent}
                            onChange={(e) =>
                              updateRow(row.key, (r) => ({ ...r, discount_percent: e.target.value }))
                            }
                            className="w-full h-8 px-1.5 text-right rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                          />
                        </td>

                        <td className="px-1.5 py-2">
                          <select
                            disabled={!isGstActive}
                            value={row.gst_percent}
                            onChange={(e) => {
                              const nextGst = e.target.value;
                              updateRow(row.key, (r) => {
                                if (isGstActive && r.price_inclusive === '1') {
                                  const newDisplay = displayFromNet(r.base_price, num(nextGst), true);
                                  return {
                                    ...r,
                                    gst_percent: nextGst,
                                    unit_price: newDisplay.toFixed(2),
                                  };
                                }
                                return {
                                  ...r,
                                  gst_percent: nextGst,
                                  base_price: netFromDisplay(num(r.unit_price), num(nextGst), false),
                                };
                              });
                            }}
                            className="w-full h-8 px-1.5 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 disabled:opacity-50"
                          >
                            {['0', '5', '12', '18', '28'].map((g) => (
                              <option key={g} value={g}>
                                {g}%
                              </option>
                            ))}
                          </select>
                          {calc.gstPct > 0 && (
                            <div className="text-[10px] text-gray-400 mt-0.5 leading-tight">
                              CGST {calc.gstPct / 2}% + SGST {calc.gstPct / 2}%
                            </div>
                          )}
                        </td>

                        <td className="px-1.5 py-2">
                          <select
                            disabled={!isGstActive}
                            value={row.price_inclusive}
                            onChange={(e) => {
                              const nextMode = e.target.value as '0' | '1';
                              updateRow(row.key, (r) => {
                                const newInc = nextMode === '1';
                                const newDisplay = displayFromNet(
                                  r.base_price,
                                  isGstActive ? num(r.gst_percent) : 0,
                                  newInc
                                );
                                return {
                                  ...r,
                                  price_inclusive: nextMode,
                                  unit_price: newDisplay.toFixed(2),
                                };
                              });
                            }}
                            className="w-full h-8 px-1.5 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 disabled:opacity-50"
                          >
                            <option value="0">Excl. GST</option>
                            <option value="1">Incl. GST</option>
                          </select>
                        </td>

                        <td className="px-2 py-3 text-right font-bold whitespace-nowrap">
                          {calc.lineTotal.toFixed(2)}
                        </td>

                        <td className="px-1 py-2 text-center">
                          <button
                            type="button"
                            onClick={() =>
                              setRows((prev) =>
                                prev.length > 1
                                  ? prev.filter((r) => r.key !== row.key)
                                  : [emptyRow(defaultUnitId)]
                              )
                            }
                            className="w-7 h-7 rounded border border-red-300 text-red-600 hover:bg-red-50 inline-flex items-center justify-center cursor-pointer"
                            title="Remove row"
                          >
                            <X className="w-3.5 h-3.5" />
                          </button>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
                <tfoot className="bg-gray-50/90 dark:bg-gray-700/50 border-t border-[#e6e8ee] dark:border-gray-700 font-bold text-gray-900 dark:text-white">
                  <tr>
                    <td colSpan={2} className="px-3 py-2.5 text-right text-[11px] uppercase tracking-wide text-gray-600 dark:text-gray-300">
                      Total ({rows.length} {rows.length === 1 ? 'item' : 'items'})
                    </td>
                    <td className="px-2 py-2.5 text-right tabular-nums text-[#8a4b18] dark:text-[#f6d365]">
                      {Number(summary.totalQty.toFixed(4))}
                    </td>
                    <td colSpan={5} className="px-2 py-2.5" />
                    <td className="px-2 py-2.5 text-right tabular-nums whitespace-nowrap">
                      {summary.linesTotal.toFixed(2)}
                    </td>
                    <td className="px-1 py-2.5" />
                  </tr>
                </tfoot>
              </table>
            </div>

            {/* Info Strip (bill-strip) */}
            <div className="px-3 py-2 rounded-lg bg-amber-50/70 dark:bg-amber-950/20 border border-amber-200/80 dark:border-amber-900/40 text-xs text-gray-700 dark:text-gray-300 flex items-start gap-2">
              <Info className="w-4 h-4 text-[#8a4b18] shrink-0 mt-0.5" />
              <span>
                Type item name, unit, qty and price. Missing products are created/updated automatically when
                you save purchase. Batch and best-before details apply to stock when the bill status is{' '}
                <strong>Received</strong>.
              </span>
            </div>

            {/* Terms & conditions / Notes + Supplier Bill Upload */}
            <div className="space-y-3">
              <div>
                <label className="block text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-1">
                  Terms &amp; conditions / Notes
                </label>
                <textarea
                  rows={2}
                  maxLength={500}
                  value={notes}
                  onChange={(e) => setNotes(e.target.value)}
                  placeholder="Payment terms, delivery instructions or supplier notes"
                  className="w-full p-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>

              {!importFocus && (
              <div className="p-3 rounded-lg border border-[#e6e8ee] dark:border-gray-700 bg-gray-50/60 dark:bg-gray-700/20 space-y-2">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <label className="block text-xs font-semibold text-gray-700 dark:text-gray-200">
                    Supplier bill (PDF, Bill Photo, CSV, Excel)
                  </label>
                  <Link
                    to="/settings/ai"
                    className="text-[11px] font-medium text-[#0d6efd] hover:underline inline-flex items-center gap-1"
                  >
                    <Sparkles className="w-3 h-3" /> AI Bill Reader Settings
                  </Link>
                </div>
                <input
                  ref={fileInputRef}
                  type="file"
                  accept=".pdf,.jpg,.jpeg,.png,.webp,.csv,.xls,.xlsx,application/pdf,image/jpeg,image/png,image/webp,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                  className="block w-full text-xs text-gray-600 dark:text-gray-300 file:mr-3 file:py-1.5 file:px-3 file:rounded file:border file:border-gray-300 file:bg-white file:text-xs file:font-medium hover:file:bg-gray-50"
                />
                <div className="text-[11px] text-gray-500 dark:text-gray-400">
                  Select a supplier GST PDF or photo bill and click <strong>Extract &amp; Auto-Fill with AI</strong> to populate Supplier, Bill No., GST, and Item Details automatically.
                </div>
                <div className="flex flex-wrap items-center gap-2 pt-0.5">
                  <button
                    type="button"
                    disabled={extracting}
                    onClick={() => void handleExtractPreview()}
                    className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] disabled:opacity-60 text-white text-xs font-semibold shadow-xs cursor-pointer"
                  >
                    {extracting ? (
                      <>
                        <Loader2 className="w-3.5 h-3.5 animate-spin" />
                        Reading bill with AI...
                      </>
                    ) : (
                      <>
                        <Sparkles className="w-3.5 h-3.5" />
                        Extract &amp; Auto-Fill with AI
                      </>
                    )}
                  </button>
                  <span className="text-[11px] text-gray-500 dark:text-gray-400">
                    Populates the Item Details table above for instant review before saving.
                  </span>
                </div>
              </div>
              )}
            </div>
          </div>

          {/* Right Sidebar (3 cols): Charges + Totals + Save Purchase */}
          <aside className="xl:col-span-3 space-y-3">
            {/* Charges */}
            <div className="rounded-xl border border-[#e6e8ee] dark:border-gray-700 bg-gray-50/40 dark:bg-gray-800/60 p-3.5 space-y-2.5">
              <div className="text-xs font-bold uppercase tracking-wide text-gray-700 dark:text-gray-200 inline-flex items-center gap-1.5">
                <Calculator className="w-3.5 h-3.5 text-[#8a4b18]" /> Charges
              </div>
              <div className="space-y-2 text-xs">
                <div>
                  <label className="block text-gray-600 dark:text-gray-300 mb-1">Bill discount</label>
                  <input
                    type="number"
                    step="0.01"
                    min="0"
                    value={billDiscount}
                    onChange={(e) => setBillDiscount(e.target.value)}
                    className="w-full h-8 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  />
                </div>
                <div>
                  <label className="block text-gray-600 dark:text-gray-300 mb-1">Freight</label>
                  <input
                    type="number"
                    step="0.01"
                    min="0"
                    value={freight}
                    onChange={(e) => setFreight(e.target.value)}
                    className="w-full h-8 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  />
                </div>
                <div>
                  <label className="block text-gray-600 dark:text-gray-300 mb-1">Other charges</label>
                  <input
                    type="number"
                    step="0.01"
                    min="0"
                    value={additionalCharges}
                    onChange={(e) => setAdditionalCharges(e.target.value)}
                    className="w-full h-8 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  />
                </div>
              </div>
            </div>

            {/* Totals */}
            <div className="rounded-xl border border-[#e6e8ee] dark:border-gray-700 bg-gray-50/40 dark:bg-gray-800/60 p-3.5 space-y-2">
              <div className="text-xs font-bold uppercase tracking-wide text-gray-700 dark:text-gray-200 inline-flex items-center gap-1.5">
                <Coins className="w-3.5 h-3.5 text-[#8a4b18]" /> Totals
              </div>
              <div className="space-y-1.5 text-xs">
                <div className="flex justify-between text-gray-600 dark:text-gray-300">
                  <span>Items total</span>
                  <span>{summary.subtotal.toFixed(2)}</span>
                </div>
                <div className="flex justify-between text-gray-600 dark:text-gray-300">
                  <span>Freight &amp; charges</span>
                  <span>{summary.extra.toFixed(2)}</span>
                </div>
                <div className="flex justify-between text-gray-600 dark:text-gray-300">
                  <span>Round off</span>
                  <span>{summary.roundOff.toFixed(2)}</span>
                </div>
                <div className="mt-2 px-3 py-2 rounded-lg bg-[#f6ebe0] dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 flex items-center justify-between">
                  <span className="font-bold text-gray-900 dark:text-white">Estimated total</span>
                  <strong className="text-lg font-extrabold text-[#5a2f0e] dark:text-[#f6d365]">
                    {summary.total.toFixed(2)}
                  </strong>
                </div>
              </div>
              <div className="text-[11px] text-gray-500 dark:text-gray-400 leading-relaxed pt-1">
                {!isGstActive
                  ? 'Non-GST bill: no tax is added.'
                  : 'Excl. GST adds GST to the purchase price. Incl. GST recalculates the price when GST% changes; CGST/SGST or IGST is decided on save.'}
              </div>
            </div>

            {/* Save Purchase Action */}
            <button
              type="submit"
              disabled={saveMut.isPending}
              className="w-full py-2.5 px-4 rounded-lg bg-[#8a4b18] hover:bg-[#693813] disabled:opacity-60 text-white text-sm font-bold inline-flex items-center justify-center gap-1.5 shadow-sm cursor-pointer"
            >
              <Save className="w-4 h-4" />
              {saveMut.isPending ? 'Saving...' : 'Save Purchase'}
            </button>
          </aside>
        </div>
      </form>
    </div>
  );
}
