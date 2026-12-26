# Invoice and tag designers

## Invoice designer
Block based (no free canvas). Blocks: header, business, party, items table, old gold, payments,
tax summary, totals, terms, signatures, QR.
Admin can reorder, hide, choose columns, rename labels, add a second language, pick A4, A5 or
80 mm, and set simple display rules (field is present / greater than).
```json
{"paper":"A4","margins_mm":10,"language2":"hi","blocks":[
  {"type":"header","show_logo":true},
  {"type":"items","columns":["description","huid","gross_wt","net_wt","rate","making","line_total"]},
  {"type":"tax_summary"},{"type":"totals"},{"type":"terms","text":""}]}
```
- Field catalogue is a whitelist per document type. No cost or margin fields exist in it.
- Render: JSON -> Blade template -> HTML -> PDF (Browsershot). Embed fonts, including Devanagari.
- Escape all user text. No custom HTML or scripts from users.
- Live preview with sample data. Versioned; an issued invoice keeps its template version.

## Tag designer
Canvas in millimetres. Elements: text, field, barcode (Code128), QR, line, image (logo).
Properties: x, y, width, height, font size, rotation. Label setup: size, gap, columns, DPI (203/300).
Fields: tag_no, purity, gross_wt, stone_wt, net_wt, huid, size, price, design_code, cost_code.
`cost_code` uses a configurable letter map and needs `cost.view` to add or edit.

## Printing
- Server turns template plus tag data into TSPL (ZPL as second driver) behind one interface.
- Angular sends the commands to QZ Tray. Sign QZ requests on the server; never ship the private key.
- Show a clear message if QZ Tray is not running. Test print and printer choice per computer.
- Bulk print from receipt, import or selection. Reprint requires a reason and is logged.

## Weighing scale
Read through QZ Tray serial; port settings per computer. Accept only a stable reading.
Manual weight entry can require `tag.weight.manual`.
