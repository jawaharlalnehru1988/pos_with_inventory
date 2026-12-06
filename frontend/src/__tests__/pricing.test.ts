import { describe, expect, it } from 'vitest';
import {
  calcPackPurchase,
  calcPackSelling,
  calcRetailPrice,
  formatMoney,
  formatQty,
  STANDARD_PACK_GRAMS,
} from '@/lib/pricing';

describe('Product Pricing Engine (Phase 16-19 rules)', () => {
  it('calculates retail price with default 25% hike rounded to nearest rupee', () => {
    expect(calcRetailPrice(1000)).toBe(1250);
    expect(calcRetailPrice(800)).toBe(1000);
    expect(calcRetailPrice(799)).toBe(999);
    expect(calcRetailPrice(0)).toBe(0);
    expect(calcRetailPrice(-50)).toBe(0);
  });

  it('respects custom retail hike percentages and clamps 0-1000%', () => {
    expect(calcRetailPrice(1000, 0)).toBe(1000);
    expect(calcRetailPrice(1000, 10)).toBe(1100);
    expect(calcRetailPrice(1000, 30)).toBe(1300);
    expect(calcRetailPrice(1000, -10)).toBe(1000);
    expect(calcRetailPrice(100, 2000)).toBe(1100);
  });

  it('calculates all 7 standard pack selling prices from retail price', () => {
    const retail = 1000; // 100g = 100
    expect(calcPackSelling(retail, 100)).toBe(100); // retail / 10
    expect(calcPackSelling(retail, 50)).toBe(55); // retail / 20 + 5
    expect(calcPackSelling(retail, 25)).toBe(30); // retail / 40 + 5
    expect(calcPackSelling(retail, 20)).toBe(25); // retail / 50 + 5
    expect(calcPackSelling(retail, 250)).toBe(245); // (100 - 2) * 2.5
    expect(calcPackSelling(retail, 500)).toBe(470); // (100 - 6) * 5
    expect(calcPackSelling(retail, 1000)).toBe(940); // retail - 6%
    expect(STANDARD_PACK_GRAMS).toEqual([20, 25, 50, 100, 250, 500, 1000]);
  });

  it('calculates proportional pack purchase cost to 2 decimals', () => {
    expect(calcPackPurchase(850, 100)).toBe(85);
    expect(calcPackPurchase(850, 250)).toBe(212.5);
    expect(calcPackPurchase(850, 25)).toBe(21.25);
    expect(calcPackPurchase(850, 0)).toBe(0);
  });

  it('formats INR money and gram/kg quantities cleanly', () => {
    expect(formatMoney(1575)).toBe('₹1,575.00');
    expect(formatMoney(null)).toBe('₹0.00');
    expect(formatQty(800)).toBe('800 g');
    expect(formatQty(2500)).toBe('2.50 kg');
  });
});
