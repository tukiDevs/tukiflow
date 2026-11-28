# TukiFlow – Buy Now Button & Direct Checkout for WooCommerce

TukiFlow takes the extra steps out of buying in WooCommerce. Shoppers skip the cart with a **Buy Now button**, or buy from a **one page checkout landing page** that shows the product and the checkout together.

Payment, shipping, tax and orders stay with WooCommerce. TukiFlow prepares the cart and uses the normal WooCommerce checkout, so gateways, shipping rules and order emails keep working.

- **Install:** [TukiFlow on WordPress.org](https://wordpress.org/plugins/tukiflow-direct-checkout-woocommerce/)
- **Website and docs:** [tukidevs.com](https://tukidevs.com/tukiflow-direct-checkout-for-woocommerce/)

## About this repository

This repository holds the source code of every TukiFlow release. Each commit is one released version, and each tag (`v1.4.2`, …) matches the version on WordPress.org.

## Building from source

The PHP runs as is. The admin screens are written in React in `src/admin/` and compiled into `assets/admin/`.

Requirements: PHP 7.4+, Composer, Node.js and npm.

```bash
composer install --no-dev   # PHP libraries in vendor/ (already included)
npm install
npm run build               # compiles src/admin/ into assets/admin/
./build-zip.sh              # optional: makes an installable zip
```

## Reporting bugs

Open an issue with your WordPress, WooCommerce and PHP versions, your theme, and the steps that show the problem. For general help, the [WordPress.org support forum](https://wordpress.org/support/plugin/tukiflow-direct-checkout-woocommerce/) is also watched.

Please report security problems privately, not in a public issue: use **Report a vulnerability** on this repository's Security tab.

## Contributing

Pull requests are welcome. An accepted pull request ships in the next release, with you credited as co-author, and is closed once that release is out.

Code follows the WordPress coding standards and must stay compatible with PHP 7.4 and WordPress 6.6+. Edit `src/admin/`, never the compiled files in `assets/admin/`.

## License

GPLv2 or later. See [LICENSE](LICENSE).
