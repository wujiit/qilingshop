# QilingShop (启灵商城) 🛒

<p align="center">
  <a href="./README.md">中文</a> | <strong>English</strong>
</p>

<p align="center">
  <strong>An All-in-One Monetization & Multi-Scenario E-Commerce Plugin Built for WordPress & the QiLing Ecosystem</strong>
</p>

<p align="center">
  <a href="https://qiling.jingxialai.com/"><img src="https://img.shields.io/badge/WordPress-5.0+-21759B?logo=wordpress&logoColor=white" alt="WordPress Version" /></a>
  <a href="https://qiling.jingxialai.com/"><img src="https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white" alt="PHP Version" /></a>
  <a href="https://qiling.jingxialai.com/"><img src="https://img.shields.io/badge/Version-v2.2.9-brightgreen" alt="Version" /></a>
  <a href="https://qiling.jingxialai.com/"><img src="https://img.shields.io/badge/Author-Summer-blue" alt="Author" /></a>
</p>

---

## 📖 Overview

**QilingShop (`qilingshop`)** is an official, all-scenario monetization and e-commerce plugin tailored specifically for the **QiLing WordPress Theme** (**runs only when the QiLing parent or child theme is active**).

Rather than acting as just a simple points plugin or single-purpose store, QilingShop brings together a **points system, VIP memberships, paid resource downloads, automated virtual card/key delivery, physical e-commerce, group buying / referral / affiliate marketing, multi-gateway payments, after-sales support tickets, and mini-program API integration** in one unified commerce core. It also ships with 8 built-in translation packs (`zh_CN`, `zh_TW`, `en_US`, `ja_JP`, `ko_KR`, `de_DE`, `fr_FR`, `es_ES`).

Whether you are building a **digital download portal, paid knowledge site, software license/key shop, membership community, physical brand store, or WeChat Mini Program shop**, QilingShop provides a complete end-to-end transaction workflow.

> [!IMPORTANT]
> **Theme Requirement**: This plugin is built exclusively for the QiLing ecosystem and **only runs under the QiLing theme (`qiling`) or child theme (`qiling-child`)**. Third-party themes are not supported.

---

## ⚡ Key Features

### 1. 📁 Paid Resources & Digital Monetization
* **Multi-Cloud Drive Support**: Native encrypted download links and redirects for Baidu Netdisk, Aliyun Drive, Quark Drive, 123Pan, Thunder, and more.
* **Smart Link Validity Checking**: Built-in cloud link validity checks to safeguard user download experience.
* **Pay-to-Read & Hidden Content**: Unlock partial post content after purchase—supporting hidden text/code blocks, downloadable files, or combined offers.
* **Flexible Pricing Rules**: Pay with points, direct cash purchase, VIP free access, VIP discounts, daily download quotas, and guest checkout without login.
* **Batch Management & Dedicated Download Pages**: Batch resource editing with dedicated download and showcase pages.

### 2. 🛍️ Physical E-Commerce & Virtual Goods
* **Product & SKU Management**: Supports physical products, multi-variant SKUs, custom attributes, nested categories, and granular inventory tracking.
* **Automated Virtual Card / Key Delivery**: Batch import of virtual keys/codes, instant automated delivery upon payment, and automatic stock recovery on refunds or cancellations.
* **Cart & Checkout Flow**: Full shopping cart, multiple shipping addresses, shipping templates, express checkout, and instant payment initiation.
* **Fulfillment & Logistics Tracking**: Major courier configuration, shipping label management, and real-time shipment tracking.
* **After-Sales & Compliance**: Built-in refund workflows, after-sales ticket support, e-invoice management, and verified product reviews.

### 3. 👑 VIP Membership & User Growth
* **Multi-Tier VIP Plans**: Supports monthly, quarterly, annual, and lifetime membership tiers with flexible pricing.
* **Prorated Upgrades**: Automatically calculates price differences when existing members upgrade to a higher VIP tier.
* **Points & Task Center**: Daily check-ins, purchase cashback points, top-up bonuses, daily tasks, and full points ledger history.
* **Redemption Codes**: Batch generation and management of VIP membership redemption codes, registration invite codes, and points recharge cards.

### 4. 🚀 Social Commerce & Marketing Growth
* **Coupon System**: Site-wide coupons, category coupons, product-specific coupons, first-order coupons, and birthday coupons with threshold/discount rules.
* **Group Buying & Referral Boosts**: Time-limited group-buy campaigns and friend-boost mechanics to drive community sharing and conversions.
* **Affiliate Distribution**: Multi-level referral commissions, invite rewards, tiered rebates, and withdrawal review workflows.
* **Author Commission**: Revenue sharing for post authors and settled creators to support multi-author content monetization.
* **Live Trade Feed**: Real-time purchase broadcast ticker to increase storefront social proof.

### 5. 💳 Aggregated Payment Gateways
* **Domestic Gateways**: Alipay (Face-to-Face / Mobile Web / PC Web) and WeChat Pay (Native / JSAPI / H5 / Mini Program).
* **Aggregator Gateways**: EPay and XhPay interfaces.
* **International Payments**: PayPal and Stripe for global credit cards and cross-border checkout.
* **On-Site Wallet**: Account balance top-ups, wallet payments, and points deduction at checkout.

### 6. 📱 Mini Program & Mobile API Integration
* Standardized REST APIs designed for **Uni-app** and **WeChat Mini Programs**.
* Supports product browsing, cart, WeChat Pay, order fulfillment, points check-in, group buying, refunds, and order tracking on mobile.

### 7. 🎨 Visual Storefront Builder & Analytics
* **Modular Storefront Layouts**: Drag-and-drop storefront sections including banners, icon category grids, flash-sale/group-buy blocks, coupon popups, and masonry product feeds.
* **Operations Dashboard**: Track sales revenue, order volume, average order value, retention, top-selling items, and financial records.

---

## 🛠️ Requirements

| Component | Minimum | Recommended |
| :--- | :--- | :--- |
| **WordPress** | 5.0+ | 6.0 or higher |
| **PHP** | 7.4+ | 8.0 / 8.1 / 8.2+ |
| **MySQL / MariaDB** | 5.7+ / 10.3+ | 5.7+ / 8.0+ |
| **PHP Extensions** | `cURL`, `OpenSSL`, `JSON`, `MBString`, `GD` / `Imagick`, `bcmath` | Redis / OPcache enabled |
| **Active Theme** | **QiLing Theme (Required)** | Runs exclusively under the QiLing parent or child theme; store features activate automatically when QiLing is active |

---

## 📦 Installation & Setup

1. **Upload the Plugin**:
   Upload the `qilingshop` folder to `/wp-content/plugins/` on your WordPress site.
2. **Activate Theme & Plugin**:
   Ensure the **QiLing parent theme (`qiling`) or child theme (`qiling-child`)** is active, then go to `Plugins` -> `Installed Plugins` in WordPress Admin and activate **QilingShop**.
3. **Basic Configuration**:
   * Go to `QilingShop` -> `General Settings` to configure currency symbols, points exchange rates, and top-up options.
   * Open `Payment Settings` to enter merchant credentials and enable Alipay, WeChat Pay, PayPal, Stripe, or other gateways.
   * Go to `Products` / `Resources` to publish your first digital downloads or physical items.

---

## ⚖️ Disclaimer & Legal Notice

* **Lawful Compliance Commitment**: QiLing software and its ecosystem plugins are intended solely for lawful technical research, learning exchange, and legitimate corporate or personal website publishing.
* **Strict Prohibition of Illegal Use**: No individual, organization, or institution may use this project or any derivative works for activities that violate the laws and regulations of the People's Republic of China or the jurisdiction where the server is hosted—including, without limitation, pornography, gambling, drugs, telecom fraud, pyramid schemes, illegal fundraising, copyright infringement/piracy, or cyber gray/black-market operations.
* **Sole User Responsibility**: Users bear full legal liability and financial responsibility for all content published, transmitted, or operated using this software; the author, development team, and contributors assume no responsibility for user-operated content or business conduct.
* **No Joint Liability**: The author assumes no joint or several liability for any direct or indirect administrative penalties, lawsuits, or economic losses resulting from unlawful or non-compliant use. If any illegal activity using this software is discovered, the author reserves the right to terminate any associated support services and cooperate with law enforcement investigations.

---

## 📞 Contact & Community

For technical inquiries, feedback, or community discussions:

* 🌐 **Official Website**: [qiling.jingxialai.com](https://qiling.jingxialai.com/)
* 🖥️ **Live Demo**: [demo.jingxialai.com](https://demo.jingxialai.com/)
* 📚 **Documentation**: [www.jingxialai.com/docs/qiling](https://www.jingxialai.com/docs/qiling)
* 💬 **Official QQ Group**: `16966111`

---

<p align="center">
  Copyright &copy; 2026 QiLing Ecosystem / Summer. All Rights Reserved.
</p>
