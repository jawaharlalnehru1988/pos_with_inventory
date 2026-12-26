import React, { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { ArrowLeft, Image as ImageIcon, Plus, Save, X } from 'lucide-react';
import { api, ApiError, getCsrfToken } from '@/lib/api';
import { calcPackSelling, calcRetailPrice } from '@/lib/pricing';

interface UnitOption {
  id: number;
  name: string;
  symbol: string;
  conversion_to_base: number;
}

interface UnitRowDraft {
  unit_id: string;
  conversion_factor: string;
  purchase_price: string;
  selling_price: string;
  barcode: string;
  status: boolean;
  manual_conversion?: boolean;
  manual_purchase?: boolean;
  manual_selling?: boolean;
}

const ASSET_ORIGIN = import.meta.env.DEV ? 'http://localhost:8088' : '';

function resolveProductImageUrl(path: string): string {
  const clean = path.trim().replace(/^\/+/, '');
  if (!clean) return '';
  if (/^https?:\/\//i.test(clean)) return clean;
  if (clean.startsWith('assets/')) return `${ASSET_ORIGIN}/${clean}`;
  return `${ASSET_ORIGIN}/assets/${clean}`;
}

function num(v: string | number | undefined): number {
  const n = parseFloat(String(v ?? '0'));
  return Number.isFinite(n) ? n : 0;
}

export function ProductFormPage() {
  const qc = useQueryClient();
  const navigate = useNavigate();
  const { id } = useParams<{ id: string }>();
  const editId = id ? Number(id) : 0;
  const isEdit = editId > 0;

  const [name, setName] = useState('');
  const [sku, setSku] = useState('');
  const [barcodeMode, setBarcodeMode] = useState<'auto' | 'custom'>('auto');
  const [barcode, setBarcode] = useState('');
  const [categoryId, setCategoryId] = useState('0');
  const [brandId, setBrandId] = useState('0');
  const [countryOrigin, setCountryOrigin] = useState('');
  const [hsnCode, setHsnCode] = useState('');
  const [itemType, setItemType] = useState('product');
  const [bestBefore, setBestBefore] = useState('');
  const [bestBeforeAlertDays, setBestBeforeAlertDays] = useState('');
  const [gstPercent, setGstPercent] = useState('5');
  const [status, setStatus] = useState('1');
  const [allowNegativeStock, setAllowNegativeStock] = useState(true);
  const [description, setDescription] = useState('');

  const [baseUnitId, setBaseUnitId] = useState('1');
  const [purchasePrice, setPurchasePrice] = useState('0');
  const [previousPurchasePrice, setPreviousPurchasePrice] = useState(0);
  const [retailPrice, setRetailPrice] = useState('0');
  const [retailPriceManual, setRetailPriceManual] = useState(false);
  const [wholesalePrice, setWholesalePrice] = useState('0');
  const [labelDiscountPercent, setLabelDiscountPercent] = useState('0');
  const [minStock, setMinStock] = useState('0');
  const [maxStock, setMaxStock] = useState('0');
  const [stockQty, setStockQty] = useState(0);
  const [imagePath, setImagePath] = useState<string | null>(null);
  const [imagePreview, setImagePreview] = useState<string | null>(null);
  const [imageFile, setImageFile] = useState<File | null>(null);
  const [imageBroken, setImageBroken] = useState(false);
  const [unitRows, setUnitRows] = useState<UnitRowDraft[]>([]);
  const [loadedEditId, setLoadedEditId] = useState(0);
  const [error, setError] = useState('');

  const { data: metaRes } = useQuery({
    queryKey: ['products'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          categories: Array<{ id: number; name: string }>;
          brands: Array<{ id: number; name: string }>;
          units: UnitOption[];
          retail_hike_percent: number;
        };
      }>('/api/v1/products'),
  });

  const { data: editRes } = useQuery({
    queryKey: ['products', 'detail', editId],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          id: number;
          name: string;
          sku?: string | null;
          barcode?: string | null;
          category_id?: number | null;
          brand_id?: number | null;
          country_origin?: string | null;
          hsn_code?: string | null;
          item_type?: string | null;
          best_before?: string | null;
          best_before_alert_days?: number | null;
          gst_percent?: number;
          status?: number;
          allow_negative_stock?: number;
          description?: string | null;
          base_unit_id?: number;
          purchase_price?: number;
          retail_price?: number;
          retail_price_manual?: number;
          wholesale_price?: number;
          label_discount_percent?: number;
          min_stock?: number;
          max_stock?: number;
          stock_qty?: number;
          image_path?: string | null;
          unit_rows?: Array<{
            unit_id: number;
            conversion_factor: number;
            purchase_price: number;
            selling_price: number;
            barcode?: string | null;
            status?: number;
          }>;
        };
      }>(`/api/v1/products/${editId}`),
    enabled: isEdit,
  });

  const categories = metaRes?.data.categories ?? [];
  const brands = metaRes?.data.brands ?? [];
  const units = metaRes?.data.units ?? [];
  const hikePercent = Number(metaRes?.data.retail_hike_percent ?? 25);
  const hikeText = String(hikePercent).replace(/\.00$/, '');

  useEffect(() => {
    if (!isEdit || !editRes?.data || loadedEditId === editId) return;
    const p = editRes.data;
    setName(p.name ?? '');
    setSku(p.sku ?? '');
    setBarcode(p.barcode ?? '');
    setBarcodeMode(p.barcode ? 'custom' : 'auto');
    setCategoryId(String(p.category_id ?? 0));
    setBrandId(String(p.brand_id ?? 0));
    setCountryOrigin(p.country_origin ?? '');
    setHsnCode(p.hsn_code ?? '');
    setItemType(p.item_type ?? 'product');
    setBestBefore(p.best_before ?? '');
    setBestBeforeAlertDays(p.best_before_alert_days ? String(p.best_before_alert_days) : '');
    setGstPercent(String(p.gst_percent ?? 5));
    setStatus(String(p.status ?? 1));
    setAllowNegativeStock(Number(p.allow_negative_stock ?? 1) === 1);
    setDescription(p.description ?? '');
    setBaseUnitId(String(p.base_unit_id ?? 1));
    const loadedPurchase = Number(p.purchase_price ?? 0);
    const loadedRetail = Number(p.retail_price ?? 0);
    const expectedAutoRetail = loadedPurchase > 0 ? calcRetailPrice(loadedPurchase, hikePercent) : 0;
    const isManualRetail =
      Number(p.retail_price_manual ?? 0) === 1 ||
      (loadedPurchase > 0 && Math.abs(loadedRetail - expectedAutoRetail) > 0.01);
    setPurchasePrice(String(p.purchase_price ?? 0));
    setPreviousPurchasePrice(loadedPurchase);
    setRetailPrice(String(p.retail_price ?? 0));
    setRetailPriceManual(isManualRetail);
    setWholesalePrice(String(p.wholesale_price ?? 0));
    setLabelDiscountPercent(String(p.label_discount_percent ?? 0));
    setMinStock(String(p.min_stock ?? 0));
    setMaxStock(String(p.max_stock ?? 0));
    setStockQty(Number(p.stock_qty ?? 0));
    setImagePath(p.image_path ?? null);
    setImageBroken(false);
    setUnitRows(
      (p.unit_rows ?? []).map((u) => ({
        unit_id: String(u.unit_id),
        conversion_factor: String(u.conversion_factor),
        purchase_price: String(u.purchase_price),
        selling_price: String(u.selling_price),
        barcode: u.barcode ?? '',
        status: Number(u.status ?? 1) === 1,
      }))
    );
    setLoadedEditId(editId);
  }, [isEdit, editId, editRes, loadedEditId]);

  const recalcUnitRows = (
    rowsToUpdate: UnitRowDraft[],
    nextBaseUnitId: string,
    nextPurchaseStr: string,
    nextRetailStr: string,
    forceAll = false
  ): UnitRowDraft[] => {
    const baseUnit = units.find((u) => String(u.id) === nextBaseUnitId);
    const baseGrams = Number(baseUnit?.conversion_to_base || 0);
    const pNum = num(nextPurchaseStr);
    const rNum = num(nextRetailStr);

    return rowsToUpdate.map((row) => {
      const packUnit = units.find((u) => String(u.id) === row.unit_id);
      const packGrams = Math.round(Number(packUnit?.conversion_to_base || 0));
      const conv =
        baseGrams > 0 && packGrams > 0
          ? packGrams / baseGrams
          : Math.max(0.000001, num(row.conversion_factor));
      const effectiveGrams = packGrams > 0 ? packGrams : Math.round(conv * (baseGrams > 0 ? baseGrams : 1000));

      const nextConv =
        forceAll || !row.manual_conversion ? Number(conv.toFixed(6)).toFixed(6) : row.conversion_factor;
      const usedConv = num(nextConv) > 0 ? num(nextConv) : conv;
      const nextPurchase =
        forceAll || !row.manual_purchase ? (Math.round(pNum * usedConv * 100) / 100).toFixed(2) : row.purchase_price;
      const nextSelling =
        forceAll || !row.manual_selling
          ? calcPackSelling(rNum, effectiveGrams).toFixed(2)
          : row.selling_price;

      return {
        ...row,
        conversion_factor: nextConv,
        purchase_price: nextPurchase,
        selling_price: nextSelling,
      };
    });
  };

  const handlePurchasePriceChange = (val: string) => {
    setPurchasePrice(val);
    const p = num(val);
    const costIncreased = p > previousPurchasePrice + 0.005;
    setPreviousPurchasePrice(p);
    let effectiveRetailStr = retailPrice;
    if (costIncreased || !retailPriceManual) {
      const nextRetail = p > 0 ? calcRetailPrice(p, hikePercent) : 0;
      effectiveRetailStr = String(nextRetail);
      setRetailPrice(effectiveRetailStr);
      if (costIncreased) {
        setRetailPriceManual(false);
      }
    }
    setUnitRows((prev) => recalcUnitRows(prev, baseUnitId, val, effectiveRetailStr));
  };

  const handleRetailPriceChange = (val: string) => {
    setRetailPrice(val);
    setRetailPriceManual(true);
    // When admin explicitly edits Retail price, recalculate Selling price across all pack units
    setUnitRows((prev) =>
      recalcUnitRows(
        prev.map((r) => ({ ...r, manual_selling: false })),
        baseUnitId,
        purchasePrice,
        val
      )
    );
  };

  const handleBaseUnitChange = (nextBaseId: string) => {
    setBaseUnitId(nextBaseId);
    setUnitRows((prev) => recalcUnitRows(prev, nextBaseId, purchasePrice, retailPrice));
  };

  const deriveUnitRow = (unitIdStr: string, existing: UnitRowDraft): UnitRowDraft => {
    const cleanRow: UnitRowDraft = {
      ...existing,
      unit_id: unitIdStr,
      manual_conversion: false,
      manual_purchase: false,
      manual_selling: false,
    };
    const baseUnit = units.find((u) => String(u.id) === baseUnitId);
    const packUnit = units.find((u) => String(u.id) === unitIdStr);
    if (!baseUnit || !packUnit) return cleanRow;
    return recalcUnitRows([cleanRow], baseUnitId, purchasePrice, retailPrice, true)[0];
  };

  const saveMut = useMutation({
    mutationFn: async () => {
      const url = isEdit ? `/api/v1/products/${editId}` : '/api/v1/products';
      const savedRes = await api.post<{ ok: boolean; message: string; data?: { id?: number } }>(url, {
        name,
        sku,
        barcode_mode: barcodeMode,
        barcode: barcodeMode === 'custom' ? barcode : '',
        category_id: Number(categoryId || 0),
        brand_id: Number(brandId || 0),
        country_origin: countryOrigin,
        hsn_code: hsnCode,
        item_type: itemType,
        best_before: bestBefore,
        best_before_alert_days: bestBeforeAlertDays,
        gst_percent: gstPercent,
        status: Number(status),
        allow_negative_stock: allowNegativeStock ? 1 : 0,
        description,
        base_unit_id: Number(baseUnitId || 1),
        purchase_price: purchasePrice,
        retail_price: retailPrice,
        retail_price_manual: retailPriceManual ? 1 : 0,
        wholesale_price: wholesalePrice,
        mrp: retailPrice,
        label_discount_percent: labelDiscountPercent,
        min_stock: minStock,
        max_stock: maxStock,
        unit_rows: unitRows.map((u) => ({
          unit_id: Number(u.unit_id),
          conversion_factor: u.conversion_factor,
          purchase_price: u.purchase_price,
          selling_price: u.selling_price,
          barcode: u.barcode,
          status: u.status ? 1 : 0,
        })),
      });

      const targetId = isEdit ? editId : Number(savedRes.data?.id || 0);
      if (imageFile && targetId > 0) {
        const fd = new FormData();
        fd.append('image', imageFile);
        const csrf = getCsrfToken();
        const imgResp = await fetch(`/api/v1/products/${targetId}/image`, {
          method: 'POST',
          credentials: 'include',
          headers: csrf ? { 'X-CSRF-Token': csrf } : undefined,
          body: fd,
        });
        const imgJson = (await imgResp.json().catch(() => null)) as { ok?: boolean; message?: string } | null;
        if (!imgResp.ok || !imgJson?.ok) {
          throw new ApiError(imgJson?.message || 'Product saved, but image upload failed.', imgResp.status);
        }
      }

      return savedRes;
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['products'] });
      navigate('/products');
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Product could not be saved.'),
  });

  return (
    <div className="space-y-4">
      {/* Header Row (1:1 with resources/views/products/form.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">
          {isEdit ? 'Edit Product' : 'New Product'}
        </h4>
        <Link
          to="/products"
          className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-xs font-medium text-gray-700 dark:text-gray-200"
        >
          <ArrowLeft className="w-3.5 h-3.5" /> Back
        </Link>
      </div>

      {error && (
        <div className="p-3 rounded-lg bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-xs">
          {error}
        </div>
      )}

      <form
        onSubmit={(e) => {
          e.preventDefault();
          setError('');
          saveMut.mutate();
        }}
        className="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start"
      >
        {/* Left 8 columns */}
        <div className="lg:col-span-8 space-y-4">
          {/* Card 1: Basic details */}
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Basic details</h6>
            </div>
            <div className="p-4 grid grid-cols-1 md:grid-cols-12 gap-3 text-sm">
              <div className="md:col-span-6">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Product name <span className="text-red-600">*</span>
                </label>
                <input
                  type="text"
                  required
                  maxLength={180}
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>
              <div className="md:col-span-6">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  SKU
                </label>
                <input
                  type="text"
                  maxLength={80}
                  value={sku}
                  onChange={(e) => setSku(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>

              <div className="md:col-span-12">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Base barcode
                </label>
                <div className="flex items-center gap-4 text-xs">
                  <label className="inline-flex items-center gap-1.5 cursor-pointer">
                    <input
                      type="radio"
                      name="barcode_mode"
                      checked={barcodeMode === 'auto'}
                      onChange={() => setBarcodeMode('auto')}
                    />
                    Auto assign
                  </label>
                  <label className="inline-flex items-center gap-1.5 cursor-pointer">
                    <input
                      type="radio"
                      name="barcode_mode"
                      checked={barcodeMode === 'custom'}
                      onChange={() => setBarcodeMode('custom')}
                    />
                    Custom barcode
                  </label>
                </div>
                {barcodeMode === 'auto' ? (
                  <div className="text-xs text-gray-500 dark:text-gray-400 mt-1">
                    A unique EAN-13 barcode is generated automatically when the product is saved.
                  </div>
                ) : (
                  <div className="mt-2">
                    <input
                      type="text"
                      maxLength={80}
                      placeholder="Enter barcode value"
                      value={barcode}
                      onChange={(e) => setBarcode(e.target.value)}
                      className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                    />
                    <div className="text-xs text-gray-500 dark:text-gray-400 mt-1">
                      Use the value already printed on your labels or packaging.
                    </div>
                  </div>
                )}
              </div>

              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Category
                </label>
                <select
                  value={categoryId}
                  onChange={(e) => setCategoryId(e.target.value)}
                  className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                >
                  <option value="0">None</option>
                  {categories.map((c) => (
                    <option key={c.id} value={String(c.id)}>
                      {c.name}
                    </option>
                  ))}
                </select>
              </div>
              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Brand
                </label>
                <select
                  value={brandId}
                  onChange={(e) => setBrandId(e.target.value)}
                  className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                >
                  <option value="0">None</option>
                  {brands.map((b) => (
                    <option key={b.id} value={String(b.id)}>
                      {b.name}
                    </option>
                  ))}
                </select>
              </div>
              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Country of origin
                </label>
                <input
                  type="text"
                  maxLength={100}
                  placeholder="India"
                  value={countryOrigin}
                  onChange={(e) => setCountryOrigin(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>

              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  HSN code
                </label>
                <input
                  type="text"
                  maxLength={20}
                  placeholder="0802"
                  value={hsnCode}
                  onChange={(e) => setHsnCode(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>
              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Item type
                </label>
                <input
                  type="text"
                  maxLength={40}
                  placeholder="Dry fruit, packet, spice..."
                  value={itemType}
                  onChange={(e) => setItemType(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>
              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Best before
                </label>
                <input
                  type="date"
                  value={bestBefore}
                  onChange={(e) => setBestBefore(e.target.value)}
                  className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
                <div className="text-[11px] text-gray-500 mt-0.5">
                  Printed on barcode labels. Leave blank if not applicable.
                </div>
              </div>

              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Alert days for this item
                </label>
                <input
                  type="number"
                  min={1}
                  max={365}
                  placeholder="Use global setting"
                  value={bestBeforeAlertDays}
                  onChange={(e) => setBestBeforeAlertDays(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
                <div className="text-[11px] text-gray-500 mt-0.5">
                  Blank uses the global window in Best Before Alerts settings.
                </div>
              </div>
              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  GST percent
                </label>
                <input
                  type="number"
                  step="0.01"
                  min="0"
                  max="100"
                  value={gstPercent}
                  onChange={(e) => setGstPercent(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>
              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Status
                </label>
                <select
                  value={status}
                  onChange={(e) => setStatus(e.target.value)}
                  className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                >
                  <option value="1">Active</option>
                  <option value="0">Inactive</option>
                </select>
              </div>

              <div className="md:col-span-6">
                <label className="inline-flex items-center gap-2 text-xs font-medium cursor-pointer">
                  <input
                    type="checkbox"
                    checked={allowNegativeStock}
                    onChange={(e) => setAllowNegativeStock(e.target.checked)}
                  />
                  Allow negative stock
                </label>
                <div className="text-[11px] text-gray-500 mt-0.5">
                  Items created from a sale need this before they can be oversold.
                </div>
              </div>

              <div className="md:col-span-12">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Description
                </label>
                <textarea
                  rows={2}
                  maxLength={1000}
                  value={description}
                  onChange={(e) => setDescription(e.target.value)}
                  className="w-full p-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>
            </div>
          </div>

          {/* Card 2: Base unit and prices */}
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 flex flex-wrap items-center justify-between gap-2">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Base unit and prices</h6>
              <span className="text-xs text-gray-500 dark:text-gray-400">
                Prices below are per selected base unit
              </span>
            </div>
            <div className="p-4 grid grid-cols-1 md:grid-cols-12 gap-3 text-sm">
              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Base unit <span className="text-red-600">*</span>
                </label>
                <select
                  required
                  value={baseUnitId}
                  onChange={(e) => handleBaseUnitChange(e.target.value)}
                  className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                >
                  {units.map((u) => (
                    <option key={u.id} value={String(u.id)}>
                      {u.name} ({u.symbol})
                    </option>
                  ))}
                </select>
                <div className="text-[11px] text-gray-500 mt-0.5">
                  Stock is stored and valued in this unit. For loose Almond stock, use Kilogram; 7.75 in stock means 7.75 kg.
                </div>
              </div>

              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Purchase price (incl. GST)
                </label>
                <input
                  type="number"
                  step="0.01"
                  min="0"
                  value={purchasePrice}
                  onChange={(e) => handlePurchasePriceChange(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
                <div className="text-[11px] text-gray-500 mt-0.5">
                  Enter the GST-inclusive price for 1 kg. Retail and MRP are calculated from it.
                </div>
              </div>

              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Retail price (+{hikeText}% default)
                </label>
                <input
                  type="number"
                  step="0.01"
                  min="0"
                  value={retailPrice}
                  onChange={(e) => handleRetailPriceChange(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
                <div className="text-[11px] text-gray-500 mt-0.5">
                  Auto-fills at purchase price + {hikeText}%, but you can edit it.
                </div>
              </div>

              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Wholesale price
                </label>
                <input
                  type="number"
                  step="0.01"
                  min="0"
                  value={wholesalePrice}
                  onChange={(e) => setWholesalePrice(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>

              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  MRP (= retail)
                </label>
                <input
                  type="number"
                  step="0.01"
                  min="0"
                  value={retailPrice}
                  readOnly
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-gray-100 dark:bg-gray-700/60"
                />
                <div className="text-[11px] text-gray-500 mt-0.5">Always the same as the retail price.</div>
              </div>

              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Item discount % for barcode labels
                </label>
                <input
                  type="number"
                  step="0.01"
                  min="0"
                  max="100"
                  value={labelDiscountPercent}
                  onChange={(e) => setLabelDiscountPercent(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
                <div className="text-[11px] text-gray-500 mt-0.5">
                  Overrides category discount when greater than zero.
                </div>
              </div>

              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Minimum stock
                </label>
                <input
                  type="number"
                  step="0.0001"
                  min="0"
                  value={minStock}
                  onChange={(e) => setMinStock(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>

              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Maximum stock
                </label>
                <input
                  type="number"
                  step="0.0001"
                  min="0"
                  value={maxStock}
                  onChange={(e) => setMaxStock(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>

              <div className="md:col-span-4">
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Current stock
                </label>
                <input
                  type="text"
                  readOnly
                  value={stockQty.toFixed(4)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-gray-100 dark:bg-gray-700/60"
                />
                <div className="text-[11px] text-gray-500 mt-0.5">
                  Stock is changed through stock movements in Phase 3.
                </div>
              </div>
            </div>
          </div>

          {/* Card 3: Additional units / pack conversions */}
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 flex items-center justify-between">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">
                Additional units / pack conversions
              </h6>
              <button
                type="button"
                onClick={() => {
                  const firstOther = units.find((u) => String(u.id) !== baseUnitId) ?? units[0];
                  const baseRow: UnitRowDraft = {
                    unit_id: firstOther ? String(firstOther.id) : '1',
                    conversion_factor: '1',
                    purchase_price: '0',
                    selling_price: '0',
                    barcode: '',
                    status: true,
                  };
                  setUnitRows((prev) => [...prev, deriveUnitRow(baseRow.unit_id, baseRow)]);
                }}
                className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md border border-[#0d6efd] text-[#0d6efd] hover:bg-blue-50 dark:hover:bg-blue-950/30 text-xs font-medium cursor-pointer"
              >
                <Plus className="w-3.5 h-3.5" /> Add unit
              </button>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-xs">
                <thead className="bg-gray-50 dark:bg-gray-700/40 text-xs text-gray-500 border-b border-[#e6e8ee] dark:border-gray-700">
                  <tr>
                    <th className="text-center px-2 py-2 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                    <th className="text-left px-3 py-2 font-semibold w-[22%]">Unit</th>
                    <th className="text-left px-2 py-2 font-semibold w-[19%]">Conversion to base</th>
                    <th className="text-left px-2 py-2 font-semibold w-[17%]">Purchase price</th>
                    <th className="text-left px-2 py-2 font-semibold w-[17%]">Selling price</th>
                    <th className="text-left px-2 py-2 font-semibold w-[17%]">Barcode</th>
                    <th className="text-center px-2 py-2 font-semibold">Active</th>
                    <th className="w-9 px-2 py-2" />
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                  {unitRows.map((row, idx) => (
                    <tr key={idx}>
                      <td className="px-2 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-3 py-2">
                        <select
                          required
                          value={row.unit_id}
                          onChange={(e) =>
                            setUnitRows((prev) =>
                              prev.map((r, i) => (i === idx ? deriveUnitRow(e.target.value, r) : r))
                            )
                          }
                          className="w-full h-8 px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        >
                          {units.map((u) => (
                            <option key={u.id} value={String(u.id)}>
                              {u.name} ({u.symbol})
                            </option>
                          ))}
                        </select>
                      </td>
                      <td className="px-2 py-2">
                        <input
                          type="number"
                          step="0.000001"
                          min="0.000001"
                          required
                          value={row.conversion_factor}
                          onChange={(e) =>
                            setUnitRows((prev) =>
                              prev.map((r, i) =>
                                i === idx
                                  ? { ...r, conversion_factor: e.target.value, manual_conversion: true }
                                  : r
                              )
                            )
                          }
                          className="w-full h-8 px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        />
                      </td>
                      <td className="px-2 py-2">
                        <input
                          type="number"
                          step="0.01"
                          min="0"
                          value={row.purchase_price}
                          onChange={(e) =>
                            setUnitRows((prev) =>
                              prev.map((r, i) =>
                                i === idx
                                  ? { ...r, purchase_price: e.target.value, manual_purchase: true }
                                  : r
                              )
                            )
                          }
                          className="w-full h-8 px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        />
                      </td>
                      <td className="px-2 py-2">
                        <input
                          type="number"
                          step="0.01"
                          min="0"
                          value={row.selling_price}
                          onChange={(e) =>
                            setUnitRows((prev) =>
                              prev.map((r, i) =>
                                i === idx
                                  ? { ...r, selling_price: e.target.value, manual_selling: true }
                                  : r
                              )
                            )
                          }
                          className="w-full h-8 px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        />
                      </td>
                      <td className="px-2 py-2">
                        <input
                          type="text"
                          maxLength={80}
                          value={row.barcode}
                          onChange={(e) =>
                            setUnitRows((prev) =>
                              prev.map((r, i) => (i === idx ? { ...r, barcode: e.target.value } : r))
                            )
                          }
                          className="w-full h-8 px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        />
                      </td>
                      <td className="px-2 py-2 text-center">
                        <input
                          type="checkbox"
                          checked={row.status}
                          onChange={(e) =>
                            setUnitRows((prev) =>
                              prev.map((r, i) => (i === idx ? { ...r, status: e.target.checked } : r))
                            )
                          }
                        />
                      </td>
                      <td className="px-2 py-2 text-center">
                        <button
                          type="button"
                          onClick={() => setUnitRows((prev) => prev.filter((_, i) => i !== idx))}
                          className="w-7 h-7 rounded border border-red-300 text-red-600 hover:bg-red-50 inline-flex items-center justify-center cursor-pointer"
                          title="Remove"
                        >
                          <X className="w-3.5 h-3.5" />
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <div className="px-4 py-3 text-xs text-gray-500 dark:text-gray-400 leading-relaxed">
              <strong>Base unit</strong> is how stock is held. <strong>Additional units</strong> are the packs
              you sell or transfer. Conversion means &ldquo;how many base units are in one pack&rdquo;. With
              Almond base unit Kilogram: 100g pack = <strong>0.1</strong> kg, 250g pack ={' '}
              <strong>0.25</strong> kg, 500g pack = <strong>0.5</strong> kg. Pack selling prices are calculated
              from the retail price only and rounded to the nearest rupee: 100g = retail/10, 50g = retail/20+5,
              25g = retail/40+5, 20g = retail/50+5, 250g = (100g−2)×2.5, 500g = (100g−6)×5 and 1kg = retail−6%.
              Choosing a pack unit fills the conversion and purchase cost from its gram equivalent; every field
              stays editable. Leave a unit barcode blank to have a unique one generated automatically when the
              product is saved. POS and stock transfer will use these unit prices automatically. The base unit
              row is created from the prices above.
            </div>
          </div>
        </div>

        {/* Right 4 columns */}
        <div className="lg:col-span-4 space-y-4">
          {/* Product image */}
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Product image</h6>
            </div>
            <div className="p-4 text-center space-y-3">
              {(imagePreview || imagePath) && !imageBroken ? (
                <img
                  src={imagePreview || resolveProductImageUrl(imagePath!)}
                  alt="Product"
                  onError={() => setImageBroken(true)}
                  className="mx-auto rounded max-h-44 object-contain"
                />
              ) : (
                <div className="w-16 h-16 mx-auto rounded-xl bg-amber-50 dark:bg-gray-700 text-[#8a4b18] dark:text-[#f6d365] flex items-center justify-center">
                  <ImageIcon className="w-7 h-7" />
                </div>
              )}
              <input
                type="file"
                accept="image/jpeg,image/png,image/gif,image/webp"
                onChange={(e) => {
                  const f = e.target.files?.[0] ?? null;
                  setImageFile(f);
                  if (f) {
                    setImageBroken(false);
                    setImagePreview(URL.createObjectURL(f));
                  }
                }}
                className="block w-full text-xs text-gray-600 dark:text-gray-300 file:mr-3 file:py-1.5 file:px-3 file:rounded file:border file:border-gray-300 dark:file:border-gray-600 file:bg-white dark:file:bg-gray-700 file:text-gray-800 dark:file:text-gray-100 file:text-xs file:font-medium hover:file:bg-gray-50 dark:hover:file:bg-gray-600"
              />
              <div className="text-xs text-gray-500">JPG, PNG, GIF or WebP up to 5 MB.</div>
            </div>
          </div>

          {/* Save product */}
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Save product</h6>
            </div>
            <div className="p-4 space-y-3">
              <button
                type="submit"
                disabled={saveMut.isPending}
                className="w-full py-2.5 px-4 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] disabled:opacity-60 text-white text-sm font-semibold inline-flex items-center justify-center gap-1.5 cursor-pointer"
              >
                <Save className="w-4 h-4" />
                {saveMut.isPending ? 'Saving...' : isEdit ? 'Update Product' : 'Save Product'}
              </button>
              <div className="text-xs text-gray-500 dark:text-gray-400">
                Stock quantities are never edited here. They will be maintained through purchase, opening
                stock and stock movement screens.
              </div>
            </div>
          </div>
        </div>
      </form>
    </div>
  );
}
