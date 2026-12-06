<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/**
 * Builds GSTN offline-utility style JSON for GSTR-1 and GSTR-3B from recorded
 * sales and purchases. It deliberately reports only data the POS actually
 * stores; unsupported GST fields are left empty and surfaced as warnings.
 */
final class GstReturnService
{
    private const VERSION = 'GST3.2.1';
    private const B2CL_THRESHOLD = 100000.0;

    /** @var array<string,string> */
    private const UQC = [
        'kg' => 'KGS', 'kgs' => 'KGS', 'kilogram' => 'KGS', 'kilograms' => 'KGS',
        'g' => 'GRM', 'gm' => 'GRM', 'gram' => 'GRM', 'grams' => 'GRM',
        'pcs' => 'NOS', 'pc' => 'NOS', 'piece' => 'NOS', 'pieces' => 'NOS',
        'nos' => 'NOS', 'no' => 'NOS', 'unit' => 'NOS', 'units' => 'NOS',
        'box' => 'BOX', 'boxes' => 'BOX', 'pack' => 'PK', 'packs' => 'PK',
        'packet' => 'PK', 'packets' => 'PK',
        'l' => 'LTR', 'ltr' => 'LTR', 'litre' => 'LTR', 'litres' => 'LTR',
        'ml' => 'MLT',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<string,mixed> */
    public function build(string $period): array
    {
        [$from, $to, $fp] = $this->periodBounds($period);
        $shop = $this->shop();
        $sales = $this->sales($from, $to);
        $purchases = $this->purchases($from, $to);

        $gstr1 = $this->gstr1($fp, $from, $to, $shop, $sales);
        $gstr3b = $this->gstr3b($fp, $from, $to, $shop['state_code'], $sales, $purchases);

        return [
            'period' => $period,
            'fp' => $fp,
            'from' => $from,
            'to' => $to,
            'gstin' => $shop['gstin'],
            'stateCode' => $shop['state_code'],
            'shopName' => $shop['shop_name'],
            'warnings' => $this->warnings($shop, $sales, $purchases),
            'gstr1' => $gstr1,
            'gstr3b' => $gstr3b,
            'preview' => $this->preview($gstr1, $gstr3b),
        ];
    }

    /** @return array{0:string,1:string,2:string} */
    private function periodBounds(string $period): array
    {
        if (!preg_match('/^(\d{4})-(\d{2})$/', trim($period), $m)) {
            throw new RuntimeException('Return period must be in YYYY-MM format.');
        }
        $year = (int) $m[1];
        $month = (int) $m[2];
        if ($month < 1 || $month > 12) {
            throw new RuntimeException('Return month is invalid.');
        }
        $from = sprintf('%04d-%02d-01', $year, $month);
        $to = date('Y-m-t', strtotime($from)) ?: $from;
        return [$from, $to, sprintf('%02d%04d', $month, $year)];
    }

    /** @return array{gstin:string,state_code:string,shop_name:string} */
    private function shop(): array
    {
        $row = $this->pdo->query('SELECT shop_name, gstin, state_code FROM shop_settings WHERE id = 1')->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'gstin' => $this->cleanGstin((string) ($row['gstin'] ?? '')),
            'state_code' => $this->stateCode((string) ($row['state_code'] ?? '')),
            'shop_name' => trim((string) ($row['shop_name'] ?? '')) ?: 'Dry Fruits POS',
        ];
    }

    /** @return array<int,array<string,mixed>> */
    private function sales(string $from, string $to): array
    {
        $sql = "SELECT s.id, s.invoice_no, s.sale_date, s.customer_id, s.customer_name,
                       COALESCE(c.gstin, '') AS customer_gstin,
                       COALESCE(c.state_code, '') AS customer_state_code,
                       s.place_of_supply, s.gst_mode, s.taxable_amount, s.cgst_amount,
                       s.sgst_amount, s.igst_amount, s.total AS invoice_total,
                       si.id AS item_id, si.product_name, si.hsn_code, si.unit_name,
                       si.quantity, si.base_quantity, si.taxable_value, si.cgst_rate,
                       si.cgst_amount, si.sgst_rate, si.sgst_amount, si.igst_rate, si.igst_amount
                FROM sales s
                LEFT JOIN customers c ON c.id = s.customer_id
                JOIN sale_items si ON si.sale_id = s.id
                WHERE s.deleted_at IS NULL AND s.status = 'completed'
                  AND DATE(s.sale_date) BETWEEN :from AND :to
                ORDER BY s.sale_date, s.id, si.id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['from' => $from, 'to' => $to]);

        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $id = (int) $row['id'];
            if (!isset($out[$id])) {
                $out[$id] = [
                    'id' => $id,
                    'invoice_no' => (string) $row['invoice_no'],
                    'sale_date' => (string) $row['sale_date'],
                    'customer_id' => (int) ($row['customer_id'] ?? 0),
                    'customer_name' => trim((string) ($row['customer_name'] ?? '')) ?: 'Walk-in Customer',
                    'customer_gstin' => $this->cleanGstin((string) $row['customer_gstin']),
                    'customer_state_code' => $this->stateCode((string) $row['customer_state_code']),
                    'place_of_supply' => $this->stateCode((string) $row['place_of_supply']),
                    'gst_mode' => strtolower(trim((string) $row['gst_mode'])),
                    'taxable_amount' => $this->num($row['taxable_amount']),
                    'cgst_amount' => $this->num($row['cgst_amount']),
                    'sgst_amount' => $this->num($row['sgst_amount']),
                    'igst_amount' => $this->num($row['igst_amount']),
                    'invoice_total' => $this->num($row['invoice_total']),
                    'items' => [],
                ];
            }
            $out[$id]['items'][] = [
                'id' => (int) $row['item_id'],
                'product_name' => trim((string) $row['product_name']) ?: 'Product',
                'hsn_code' => (string) ($row['hsn_code'] ?? ''),
                'unit_name' => (string) ($row['unit_name'] ?? ''),
                'quantity' => (float) $row['quantity'],
                'base_quantity' => (float) $row['base_quantity'],
                'taxable_value' => $this->num($row['taxable_value']),
                'cgst_rate' => $this->num($row['cgst_rate']),
                'cgst_amount' => $this->num($row['cgst_amount']),
                'sgst_rate' => $this->num($row['sgst_rate']),
                'sgst_amount' => $this->num($row['sgst_amount']),
                'igst_rate' => $this->num($row['igst_rate']),
                'igst_amount' => $this->num($row['igst_amount']),
            ];
        }
        return array_values($out);
    }

    /** @return array<int,array<string,mixed>> */
    private function purchases(string $from, string $to): array
    {
        $sql = "SELECT p.id, p.purchase_no, p.supplier_bill_no, p.purchase_date,
                       COALESCE(s.gstin, '') AS supplier_gstin,
                       COALESCE(s.state_code, '') AS supplier_state_code,
                       p.place_of_supply, p.gst_mode, p.taxable_amount,
                       p.cgst_amount, p.sgst_amount, p.igst_amount, p.total AS invoice_total
                FROM purchases p
                LEFT JOIN suppliers s ON s.id = p.supplier_id
                WHERE p.deleted_at IS NULL AND p.status = 'received'
                  AND p.purchase_date BETWEEN :from AND :to
                ORDER BY p.purchase_date, p.id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['from' => $from, 'to' => $to]);

        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'purchase_no' => (string) $row['purchase_no'],
                'supplier_bill_no' => (string) ($row['supplier_bill_no'] ?? ''),
                'purchase_date' => (string) $row['purchase_date'],
                'supplier_gstin' => $this->cleanGstin((string) $row['supplier_gstin']),
                'supplier_state_code' => $this->stateCode((string) $row['supplier_state_code']),
                'place_of_supply' => $this->stateCode((string) $row['place_of_supply']),
                'gst_mode' => strtolower(trim((string) $row['gst_mode'])),
                'taxable_amount' => $this->num($row['taxable_amount']),
                'cgst_amount' => $this->num($row['cgst_amount']),
                'sgst_amount' => $this->num($row['sgst_amount']),
                'igst_amount' => $this->num($row['igst_amount']),
                'invoice_total' => $this->num($row['invoice_total']),
            ];
        }
        return $out;
    }

    /** @param array{gstin:string,state_code:string,shop_name:string} $shop */
    private function gstr1(string $fp, string $from, string $to, array $shop, array $sales): array
    {
        $now = time();
        $payload = [
            'version' => self::VERSION,
            'gstin' => $shop['gstin'],
            'fp' => $fp,
            'hash' => 'hash',
            'gt' => $now,
            'cur_gt' => $now,
            'b2b' => [],
            'b2cl' => [],
            'b2cs' => [],
            'cdnr' => [],
            'cdnur' => [],
            'exp' => [],
            'at' => [],
            'atadj' => [],
            'exemp' => [
                'nil_supplies' => ['txval' => 0.0],
                'exptd_supplies' => ['txval' => 0.0],
                'ngsupplies' => ['txval' => 0.0],
            ],
            'hsn' => ['data' => [], 'hsn_b2b' => [], 'hsn_b2c' => []],
            'doc_issue' => ['doc_det' => []],
        ];

        $b2b = [];
        $b2cl = [];
        $b2cs = [];
        $hsnAll = [];
        $hsnB2b = [];
        $hsnB2c = [];
        $nonGstSupply = 0.0;

        foreach ($sales as $sale) {
            $pos = $this->salePos($sale, $shop['state_code']);
            $recipientGstin = $sale['customer_gstin'];
            $isNonGst = strtolower(trim((string) $sale['gst_mode'])) === 'none';
            $isB2b = !$isNonGst && $this->validGstin($recipientGstin);
            $isInter = $this->isInter($sale, $pos, $shop['state_code']);
            $invoiceTotal = $this->num($sale['invoice_total']);
            $isB2cl = !$isNonGst && !$isB2b && $isInter && $invoiceTotal > self::B2CL_THRESHOLD;
            if ($isNonGst) {
                $nonGstSupply += $this->num($sale['taxable_amount']);
            }
            $items = [];
            $b2clItems = [];
            $lineNo = 0;

            foreach ($sale['items'] as $item) {
                $lineNo++;
                $rate = $this->itemRate($item);
                $itemDetail = [
                    'txval' => $this->num($item['taxable_value']),
                    'rt' => $rate,
                    'camt' => $this->num($item['cgst_amount']),
                    'samt' => $this->num($item['sgst_amount']),
                    'iamt' => $this->num($item['igst_amount']),
                    'csamt' => 0.0,
                ];
                $items[] = ['num' => $lineNo, 'itm_det' => $itemDetail];
                $b2clItems[] = ['itm_det' => $itemDetail];

                $this->addHsn($hsnAll, $item, $rate);
                if (!$isNonGst) {
                    if ($isB2b) {
                        $this->addHsn($hsnB2b, $item, $rate);
                    } else {
                        $this->addHsn($hsnB2c, $item, $rate);
                    }
                }

                if (!$isNonGst && !$isB2b && !$isB2cl) {
                    $supplyType = $isInter ? 'INTER' : 'INTRA';
                    $key = $supplyType . '|' . $pos . '|' . number_format($rate, 2, '.', '');
                    if (!isset($b2cs[$key])) {
                        $b2cs[$key] = [
                            'sply_ty' => $supplyType,
                            'pos' => $pos,
                            'typ' => 'OE',
                            'rt' => $rate,
                            'txval' => 0.0,
                            'iamt' => 0.0,
                            'camt' => 0.0,
                            'samt' => 0.0,
                            'csamt' => 0.0,
                        ];
                    }
                    $b2cs[$key]['txval'] += $this->num($item['taxable_value']);
                    $b2cs[$key]['camt'] += $this->num($item['cgst_amount']);
                    $b2cs[$key]['samt'] += $this->num($item['sgst_amount']);
                    $b2cs[$key]['iamt'] += $this->num($item['igst_amount']);
                }
            }

            $invoiceDate = date('d-m-Y', strtotime((string) $sale['sale_date'])) ?: date('d-m-Y');
            if ($isB2b) {
                $b2b[$recipientGstin][] = [
                    'inum' => $sale['invoice_no'],
                    'idt' => $invoiceDate,
                    'val' => $invoiceTotal,
                    'pos' => $pos,
                    'rchrg' => 'N',
                    'inv_typ' => 'R',
                    'itms' => $items,
                ];
            } elseif ($isB2cl) {
                $b2cl[$pos][] = [
                    'inum' => $sale['invoice_no'],
                    'idt' => $invoiceDate,
                    'val' => $invoiceTotal,
                    'itms' => $b2clItems,
                ];
            }
        }

        foreach ($b2b as $ctin => $invoices) {
            $payload['b2b'][] = ['ctin' => $ctin, 'inv' => $invoices];
        }
        foreach ($b2cl as $pos => $invoices) {
            $payload['b2cl'][] = ['pos' => $pos, 'inv' => $invoices];
        }
        foreach ($b2cs as $row) {
            $payload['b2cs'][] = [
                'sply_ty' => $row['sply_ty'],
                'pos' => $row['pos'],
                'typ' => $row['typ'],
                'rt' => $row['rt'],
                'txval' => $this->num($row['txval']),
                'iamt' => $this->num($row['iamt']),
                'camt' => $this->num($row['camt']),
                'samt' => $this->num($row['samt']),
                'csamt' => 0.0,
            ];
        }
        $payload['hsn']['data'] = $this->hsnRows($hsnAll);
        $payload['hsn']['hsn_b2b'] = $this->hsnRows($hsnB2b);
        $payload['hsn']['hsn_b2c'] = $this->hsnRows($hsnB2c);
        $payload['exemp']['ngsupplies']['txval'] = $this->num($nonGstSupply);

        $invoiceNumbers = array_column($sales, 'invoice_no');
        sort($invoiceNumbers, SORT_STRING);
        $cancelStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM sales
             WHERE deleted_at IS NULL AND status = 'cancelled'
               AND DATE(sale_date) BETWEEN :from AND :to"
        );
        $cancelStmt->execute(['from' => $from, 'to' => $to]);
        $cancelled = (int) $cancelStmt->fetchColumn();
        $total = count($invoiceNumbers);
        $payload['doc_issue']['doc_det'][] = [
            'doc_num' => 1,
            'docs' => [[
                'num' => 1,
                'from' => $invoiceNumbers[0] ?? '',
                'to' => $invoiceNumbers !== [] ? $invoiceNumbers[count($invoiceNumbers) - 1] : '',
                'totnum' => $total,
                'cancel' => $cancelled,
                'net_issue' => max(0, $total - $cancelled),
            ]],
        ];

        return $payload;
    }

    /**
     * @param array<int,array<string,mixed>> $sales
     * @param array<int,array<string,mixed>> $purchases
     */
    private function gstr3b(string $fp, string $from, string $to, string $shopStateCode, array $sales, array $purchases): array
    {
        $outward = ['txval' => 0.0, 'iamt' => 0.0, 'camt' => 0.0, 'samt' => 0.0, 'csamt' => 0.0];
        $nonGst = 0.0;
        $interUnreg = [];
        foreach ($sales as $sale) {
            if (strtolower(trim((string) $sale['gst_mode'])) === 'none') {
                $nonGst += $this->num($sale['taxable_amount']);
                continue;
            }
            $outward['txval'] += $this->num($sale['taxable_amount']);
            $outward['iamt'] += $this->num($sale['igst_amount']);
            $outward['camt'] += $this->num($sale['cgst_amount']);
            $outward['samt'] += $this->num($sale['sgst_amount']);

            if (!$this->validGstin((string) $sale['customer_gstin'])) {
                $pos = $this->salePos($sale, $shopStateCode);
                if ($this->isInter($sale, $pos, $shopStateCode)) {
                    if (!isset($interUnreg[$pos])) {
                        $interUnreg[$pos] = ['pos' => $pos, 'txval' => 0.0, 'iamt' => 0.0];
                    }
                    $interUnreg[$pos]['txval'] += $this->num($sale['taxable_amount']);
                    $interUnreg[$pos]['iamt'] += $this->num($sale['igst_amount']);
                }
            }
        }

        $itc = ['txval' => 0.0, 'iamt' => 0.0, 'camt' => 0.0, 'samt' => 0.0, 'csamt' => 0.0];
        foreach ($purchases as $purchase) {
            $itc['txval'] += $this->num($purchase['taxable_amount']);
            $itc['iamt'] += $this->num($purchase['igst_amount']);
            $itc['camt'] += $this->num($purchase['cgst_amount']);
            $itc['samt'] += $this->num($purchase['sgst_amount']);
        }
        $reversal = $this->purchaseReturnTax($from, $to);
        $netItc = [
            'iamt' => max(0.0, $this->num($itc['iamt']) - $this->num($reversal['iamt'])),
            'camt' => max(0.0, $this->num($itc['camt']) - $this->num($reversal['camt'])),
            'samt' => max(0.0, $this->num($itc['samt']) - $this->num($reversal['samt'])),
        ];

        $outI = $this->num($outward['iamt']);
        $outC = $this->num($outward['camt']);
        $outS = $this->num($outward['samt']);
        $creditI = min($netItc['iamt'], $outI);
        $leftI = max(0.0, $netItc['iamt'] - $creditI);
        $creditC = min($netItc['camt'], $outC);
        $crossC = min($leftI, max(0.0, $outC - $creditC));
        $creditC += $crossC;
        $leftI = max(0.0, $leftI - $crossC);
        $creditS = min($netItc['samt'], $outS);
        $crossS = min($leftI, max(0.0, $outS - $creditS));
        $creditS += $crossS;

        $cashI = max(0.0, $outI - $creditI);
        $cashC = max(0.0, $outC - $creditC);
        $cashS = max(0.0, $outS - $creditS);

        $hasReversal = $this->num($reversal['iamt']) > 0 || $this->num($reversal['camt']) > 0 || $this->num($reversal['samt']) > 0;
        $itcRev = $hasReversal
            ? [['ty' => 'OTH',
                'iamt' => $this->num($reversal['iamt']),
                'camt' => $this->num($reversal['camt']),
                'samt' => $this->num($reversal['samt']),
                'csamt' => 0.0]]
            : [];

        return [
            'gstin' => '',
            'ret_period' => $fp,
            'sup_details' => [
                'osup_det' => [
                    'txval' => $this->num($outward['txval']),
                    'iamt' => $outI,
                    'camt' => $outC,
                    'samt' => $outS,
                    'csamt' => 0.0,
                ],
                'osup_zero' => ['txval' => 0.0, 'iamt' => 0.0, 'csamt' => 0.0],
                'osup_nil_exmp' => ['txval' => 0.0],
                'isup_rev' => ['txval' => 0.0, 'iamt' => 0.0, 'camt' => 0.0, 'samt' => 0.0, 'csamt' => 0.0],
                'osup_nongst' => ['txval' => $this->num($nonGst)],
            ],
            'inter_sup' => [
                'unreg_details' => array_values($interUnreg),
                'comp_details' => [],
                'uin_details' => [],
            ],
            'itc_elg' => [
                'itc_avl' => [[
                    'ty' => 'OTH',
                    'iamt' => $this->num($itc['iamt']),
                    'camt' => $this->num($itc['camt']),
                    'samt' => $this->num($itc['samt']),
                    'csamt' => 0.0,
                ]],
                'itc_rev' => $itcRev,
                'itc_net' => [
                    'iamt' => $this->num($netItc['iamt']),
                    'camt' => $this->num($netItc['camt']),
                    'samt' => $this->num($netItc['samt']),
                    'csamt' => 0.0,
                ],
                'itc_inelg' => [],
            ],
            'inward_sup' => ['isup_details' => [
                ['ty' => 'GST', 'inter' => ['txval' => 0.0], 'intra' => ['txval' => 0.0]],
                ['ty' => 'NONGST', 'inter' => ['txval' => 0.0], 'intra' => ['txval' => 0.0]],
            ]],
            'tx_pmt' => ['txpd' => [[
                'igst' => [
                    'tx' => $outI,
                    'citc' => $this->num($creditI),
                    'cgst_itc' => 0.0,
                    'sgst_itc' => 0.0,
                    'csamt_itc' => 0.0,
                    'csh' => $this->num($cashI),
                    'intr' => 0.0,
                    'fee' => 0.0,
                ],
                'cgst' => [
                    'tx' => $outC,
                    'citc' => $this->num($creditC),
                    'csh' => $this->num($cashC),
                    'intr' => 0.0,
                    'fee' => 0.0,
                ],
                'sgst' => [
                    'tx' => $outS,
                    'citc' => $this->num($creditS),
                    'csh' => $this->num($cashS),
                    'intr' => 0.0,
                    'fee' => 0.0,
                ],
                'cess' => ['tx' => 0.0, 'citc' => 0.0, 'csh' => 0.0, 'intr' => 0.0, 'fee' => 0.0],
            ]]],
        ];
    }

    /** @return array{iamt:float,camt:float,samt:float} */
    private function purchaseReturnTax(string $from, string $to): array
    {
        $sql = "SELECT pri.quantity AS return_qty, pi.quantity AS source_qty,
                       pi.cgst_amount, pi.sgst_amount, pi.igst_amount
                FROM purchase_return_items pri
                JOIN purchase_returns pr ON pr.id = pri.purchase_return_id
                JOIN purchase_items pi ON pi.id = pri.purchase_item_id
                JOIN purchases p ON p.id = pr.purchase_id
                WHERE pr.status = 'completed' AND pr.return_date BETWEEN :from AND :to
                  AND p.deleted_at IS NULL";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['from' => $from, 'to' => $to]);
        $totals = ['iamt' => 0.0, 'camt' => 0.0, 'samt' => 0.0];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $source = (float) $row['source_qty'];
            if ($source <= 0) {
                continue;
            }
            $ratio = (float) $row['return_qty'] / $source;
            $totals['camt'] += $this->num($row['cgst_amount']) * $ratio;
            $totals['samt'] += $this->num($row['sgst_amount']) * $ratio;
            $totals['iamt'] += $this->num($row['igst_amount']) * $ratio;
        }
        return [
            'iamt' => $this->num($totals['iamt']),
            'camt' => $this->num($totals['camt']),
            'samt' => $this->num($totals['samt']),
        ];
    }

    /** @param array<string,mixed> $gstr1 @param array<string,mixed> $gstr3b */
    private function preview(array $gstr1, array $gstr3b): array
    {
        $b2bInvoices = 0;
        foreach ($gstr1['b2b'] as $group) {
            $b2bInvoices += count($group['inv'] ?? []);
        }
        $b2clInvoices = 0;
        foreach ($gstr1['b2cl'] as $group) {
            $b2clInvoices += count($group['inv'] ?? []);
        }
        $out = $gstr3b['sup_details']['osup_det'];
        $itc = $gstr3b['itc_elg']['itc_net'];
        $cash = 0.0;
        foreach ($gstr3b['tx_pmt']['txpd'][0] ?? [] as $head) {
            if (is_array($head)) {
                $cash += $this->num($head['csh'] ?? 0);
            }
        }
        return [
            'b2b_invoices' => $b2bInvoices,
            'b2cl_invoices' => $b2clInvoices,
            'b2cs_rows' => count($gstr1['b2cs']),
            'hsn_rows' => count($gstr1['hsn']['data']),
            'outward' => $out,
            'itc_net' => $itc,
            'cash_payable' => $this->num($cash),
        ];
    }

    /**
     * @param array{gstin:string,state_code:string,shop_name:string} $shop
     * @param array<int,array<string,mixed>> $sales
     * @param array<int,array<string,mixed>> $purchases
     * @return array<int,string>
     */
    private function warnings(array $shop, array $sales, array $purchases): array
    {
        $warnings = [];
        if ($shop['gstin'] === '') {
            $warnings[] = 'Shop GSTIN is blank. Set it in Settings → Shop Profile before uploading the JSON.';
        }
        if ($shop['state_code'] === '') {
            $warnings[] = 'Shop state code is blank. Set it in Settings → Shop Profile so place-of-supply can be derived.';
        }
        $blankHsn = 0;
        foreach ($sales as $sale) {
            foreach ($sale['items'] as $item) {
                if (trim((string) $item['hsn_code']) === '') {
                    $blankHsn++;
                }
            }
        }
        if ($blankHsn > 0) {
            $warnings[] = $blankHsn . ' sale line(s) have no HSN code; the HSN summary uses 0000 for them.';
        }
        if ($sales === []) {
            $warnings[] = 'No completed sales were found in this period.';
        }
        if ($purchases === []) {
            $warnings[] = 'No received purchases were found in this period, so GSTR-3B ITC is zero.';
        }
        $warnings[] = 'Reverse charge is not recorded in the POS and is reported as nil in GSTR-3B Table 3.1(d).';
        $warnings[] = 'Credit/debit notes, exports, nil/exempt supplies, e-invoice IRN, amendments and GSTR-2B reconciliation are not included. Review before filing.';
        $warnings[] = 'B2CL uses the current ₹1,00,000 inter-state invoice threshold.';
        return $warnings;
    }

    /** @param array<string,mixed> $item */
    private function addHsn(array &$bucket, array $item, float $rate): void
    {
        $hsn = $this->hsnCode($item['hsn_code'] ?? '');
        $key = $hsn . '|' . number_format($rate, 2, '.', '');
        if (!isset($bucket[$key])) {
            $bucket[$key] = [
                'hsn_sc' => $hsn,
                'desc' => (string) $item['product_name'],
                'uqc' => $this->uqc($item['unit_name'] ?? ''),
                'qty' => 0.0,
                'val' => 0.0,
                'txval' => 0.0,
                'rt' => $rate,
                'iamt' => 0.0,
                'camt' => 0.0,
                'samt' => 0.0,
            ];
        }
        $bucket[$key]['qty'] += (float) $item['base_quantity'];
        $bucket[$key]['val'] += $this->num($item['taxable_value'])
            + $this->num($item['cgst_amount'])
            + $this->num($item['sgst_amount'])
            + $this->num($item['igst_amount']);
        $bucket[$key]['txval'] += $this->num($item['taxable_value']);
        $bucket[$key]['camt'] += $this->num($item['cgst_amount']);
        $bucket[$key]['samt'] += $this->num($item['sgst_amount']);
        $bucket[$key]['iamt'] += $this->num($item['igst_amount']);
    }

    /** @param array<string,array<string,mixed>> $bucket @return array<int,array<string,mixed>> */
    private function hsnRows(array $bucket): array
    {
        ksort($bucket);
        $rows = [];
        $num = 1;
        foreach ($bucket as $row) {
            $rows[] = [
                'num' => $num++,
                'hsn_sc' => $row['hsn_sc'],
                'desc' => $row['desc'],
                'uqc' => $row['uqc'],
                'qty' => round((float) $row['qty'], 3),
                'val' => $this->num($row['val']),
                'txval' => $this->num($row['txval']),
                'rt' => $this->num($row['rt']),
                'iamt' => $this->num($row['iamt']),
                'camt' => $this->num($row['camt']),
                'samt' => $this->num($row['samt']),
                'csamt' => 0.0,
            ];
        }
        return $rows;
    }

    /** @param array<string,mixed> $item */
    private function itemRate(array $item): float
    {
        $igst = $this->num($item['igst_rate'] ?? 0);
        if ($igst > 0) {
            return $igst;
        }
        return $this->num($this->num($item['cgst_rate'] ?? 0) + $this->num($item['sgst_rate'] ?? 0));
    }

    /** @param array<string,mixed> $sale */
    private function salePos(array $sale, string $shopStateCode): string
    {
        $candidates = [
            (string) $sale['place_of_supply'],
            (string) $sale['customer_state_code'],
            $this->validGstin((string) $sale['customer_gstin']) ? substr((string) $sale['customer_gstin'], 0, 2) : '',
            $shopStateCode,
        ];
        foreach ($candidates as $candidate) {
            $code = $this->stateCode($candidate);
            if ($code !== '') {
                return $code;
            }
        }
        return '';
    }

    /** @param array<string,mixed> $sale */
    private function isInter(array $sale, string $pos, string $shopStateCode): bool
    {
        $mode = strtolower(trim((string) $sale['gst_mode']));
        if ($mode === 'inter') {
            return true;
        }
        if ($mode === 'intra') {
            return false;
        }
        return $pos !== '' && $shopStateCode !== '' && $pos !== $shopStateCode;
    }

    private function cleanGstin(string $value): string
    {
        return strtoupper(preg_replace('/\s+/', '', trim($value)) ?? '');
    }

    private function validGstin(string $value): bool
    {
        return preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $this->cleanGstin($value)) === 1;
    }

    private function stateCode(string $value): string
    {
        $digits = preg_replace('/\D+/', '', trim($value)) ?? '';
        if ($digits === '') {
            return '';
        }
        return str_pad(substr($digits, -2), 2, '0', STR_PAD_LEFT);
    }

    private function hsnCode(string $value): string
    {
        $digits = preg_replace('/\D+/', '', trim($value)) ?? '';
        if ($digits === '') {
            return '0000';
        }
        return substr(str_pad($digits, 4, '0', STR_PAD_LEFT), 0, 8);
    }

    private function uqc(string $unit): string
    {
        return self::UQC[strtolower(trim($unit))] ?? 'NOS';
    }

    private function num(mixed $value): float
    {
        return round((float) ($value ?? 0), 2);
    }
}
