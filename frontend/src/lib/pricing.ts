/**
 * Mirrors App\Services\ProductPricingService (Phase 16-19 rules).
 */
export function calcRetailPrice(purchaseInclGst: number, hikePercent = 25): number {
  const base = Math.max(0, Number.isFinite(purchaseInclGst) ? purchaseInclGst : 0);
  const hike = Math.max(0, Math.min(1000, Number.isFinite(hikePercent) ? hikePercent : 25));
  return Math.round(base * (1 + hike / 100));
}

export function calcPackSelling(retailPrice: number, grams: number): number {
  const retail = Math.max(0, Number.isFinite(retailPrice) ? retailPrice : 0);
  const hundredGrams = Math.round((retail / 10) * 100) / 100;
  let price: number;
  switch (grams) {
    case 20:
      price = retail / 50 + 5;
      break;
    case 25:
      price = retail / 40 + 5;
      break;
    case 50:
      price = retail / 20 + 5;
      break;
    case 100:
      price = hundredGrams;
      break;
    case 250:
      price = (hundredGrams - 2) * 2.5;
      break;
    case 500:
      price = (hundredGrams - 6) * 5;
      break;
    case 1000:
      price = retail - retail * 0.06;
      break;
    default:
      price = (retail * grams) / 1000;
  }
  return Math.round(Math.max(0, price));
}

export function calcPackPurchase(purchaseInclGst: number, grams: number): number {
  if (grams < 1) return 0;
  const base = Math.max(0, Number.isFinite(purchaseInclGst) ? purchaseInclGst : 0);
  return Math.round(((base * grams) / 1000) * 100) / 100;
}

export const STANDARD_PACK_GRAMS = [20, 25, 50, 100, 250, 500, 1000] as const;

export function formatMoney(value: number | string | null | undefined): string {
  const num = Number(value ?? 0);
  if (!Number.isFinite(num)) return '₹0.00';
  return '₹' + num.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

export function formatQty(grams: number | string | null | undefined): string {
  const num = Number(grams ?? 0);
  if (!Number.isFinite(num)) return '0 g';
  if (Math.abs(num) >= 1000) {
    return `${(num / 1000).toFixed(2)} kg`;
  }
  return `${num.toFixed(0)} g`;
}
