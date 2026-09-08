# WooCommerce Shiptastic

A companion module for the official [WooCommerce](https://freescout.net/module/woocommerce/) module for [FreeScout](https://freescout.net). It adds a **Shipments** panel below "Recent Orders" in the conversation sidebar, showing each recent order's [Shiptastic](https://vendidero.com/shiptastic/) shipments: status, carrier, date sent and a tracking link.

## Requirements

- FreeScout 1.8.215 or later.
- The official **WooCommerce** module (1.0.20 or later) installed, **active**, and configured with API credentials (globally or per mailbox). The same credentials are used for shipments.
- The shop runs **Shiptastic for WooCommerce** (or a Germanized version that bundles it).

## Installation

1. Download `WooCommerceShiptastic.zip` from the [latest release](https://github.com/automaze-me/freescout-woocommerce-shiptastic/releases/latest) and extract it into FreeScout's `Modules/` directory (resulting in `Modules/WooCommerceShiptastic/`).
2. Activate **WooCommerce Shiptastic** in *Manage → Modules*.

## How it works

- The panel appears in the conversation sidebar directly below the WooCommerce module's **Recent Orders**, for the same customer emails the official module uses.
- For each of those recent orders (up to 5) the module asks the shop's REST API for the order's shipments (`wc/v3/shipments?order_id=…`, provided by Shiptastic) using the WooCommerce API credentials already configured in FreeScout. Read access to orders is all the key needs.
- Each shipment shows its number (linked to the shipment in the shop's admin), status, carrier, date sent and the tracking number linked to the carrier's tracking page. Return shipments are not shown.
- Results are cached for one hour per order. **Refresh** in the panel re-fetches the shipments; the orders themselves are refreshed through the Recent Orders panel.
- If the shop cannot be reached or Shiptastic is not installed, the panel says "Shipments could not be loaded" and retries on the next page view.

No settings of its own: if the WooCommerce module is not active or not configured, this module does nothing.

## License

MIT
