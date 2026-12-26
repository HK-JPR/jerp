# UI design: soft and minimal
Light neumorphism. Soft shadows on cards, menu and buttons only. Inputs have visible borders.
Tables are flat. Readability comes before style.

## Tokens (`src/styles/_tokens.scss`, as CSS variables)
--bg: #EEF0F4; --surface: #EEF0F4; --text: #1F2937; --text-muted: #4B5563;
--accent: #865C17; --accent-contrast: #FFFFFF; --border: #7C8494;
--danger: #B42318; --success: #146C43;
--shadow-raised: 4px 4px 10px #D3D7DE, -4px -4px 10px #FFFFFF;
--shadow-pressed: inset 3px 3px 6px #D3D7DE, inset -3px -3px 6px #FFFFFF;
--radius: 12px; font Inter (self-hosted), 14-16px, tabular numbers; spacing scale 4px.

## Components (build once in shared/ui)
button, input, select, autocomplete, date, money-input, weight-input, tag-scan-input, checkbox,
switch, card, page-header, data-table (AG Grid wrapper), dialog, confirm, toast, tabs, badge,
empty-state, skeleton. A `/ui-kit` page shows them all.

## Layout
Left menu: Home, Sales, Purchase, Stock, Production, Accounts, Reports, Settings (hidden when the
module is off or there is no permission). Top bar: scope switcher, today's rates, search/scan.

## Page patterns
List, Form, Detail, plus one Billing screen. Do not invent others without need.

## Billing screen
Cursor starts in the scan box. Items grid in the middle, customer at top, totals and payment on the
right and always visible. F2 new bill, F4 customer, F6 old gold, F8 payment, F9 save, Esc close.

## Accessibility and states
Visible focus ring, keyboard use everywhere, touch targets 40px+, status by word and colour,
loading, empty, error and no-permission states. Works from 768px wide upwards.
