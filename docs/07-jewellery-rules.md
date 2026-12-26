# Jewellery calculation rules
All values are decimals. Round half up: weight 3 places, purity 3, money 2.
Rates below are illustrative. The examples must exist as automated tests.

## Weights
- stone grams = carats x 0.2
- net = gross - stone grams - other non-metal weight (must be >= 0)
- fine = net x purity / 100

## Retail line
- wastage weight = net x wastage% / 100 ; chargeable = net + wastage weight
- metal amount = chargeable x rate of that purity
- making: per_gram (on net or gross, a setting), per_piece, percent_of_metal, fixed
- taxable = metal + making + stones + other - discount
- tax = taxable x rate; same state: CGST and SGST half each; other state: IGST
- invoice round-off to the nearest rupee as its own line (setting)

### Example A (same state)
gross 12.500, stones 2.500 ct -> net 12.000; purity 91.600 -> fine 10.992
rate 10000.00, wastage 0, making 800.00 per g net, stone 4000.00 per ct
metal 120000.00; making 9600.00; stones 10000.00; taxable 139600.00
CGST 2094.00; SGST 2094.00; total 143788.00

### Example A, old gold
old gold 5.000 g net, tested purity 80.000 -> fine 4.000; buy rate 10800.00 per fine g
value 43200.00; payable 143788.00 - 43200.00 = 100588.00
GST stays on the full new item. Old gold only reduces what is payable.

### Example B (other state)
net 8.000, purity 75.000, rate 8200.00, wastage 10% -> chargeable 8.800
metal 72160.00; making 1500.00 per piece; taxable 73660.00; IGST 2209.80
total 75869.80; round off +0.20; payable 75870.00

## Wholesale (fine weight plus labour)
- billed fine = net x (purity + wastage%) / 100 ; labour = net x labour rate
Example: net 200.000, purity 91.600, wastage 2.000 -> 187.200 g fine; labour 250.00/g = 50000.00
Party metal balance +187.200; money balance +50000.00 (plus tax as configured).
Rate cut 100.000 g at 10900.00: metal -100.000; money +1090000.00; metal left 87.200.
When unfixed metal is taxed and booked is a CA decision. Keep it a setting.

## Karigar reconciliation (always in fine weight)
loss = issued - (finished net + returned metal + scrap)
allowed = allowed% x finished fine (basis is a setting: finished or issued)
excess = max(0, loss - allowed) -> needs approval, then debit karigar metal ledger
Example: issued 100.000 g at 91.600 = 91.600 fine
finished 92.000 g = 84.272; returned 5.000 g = 4.580; scrap 1.000 g = 0.916
loss = 91.600 - 89.768 = 1.832; allowed 1.5% = 1.264; excess = 0.568
