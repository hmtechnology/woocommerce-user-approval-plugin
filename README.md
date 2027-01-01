# WooCommerce User Approval

![License](https://img.shields.io/github/license/hmtechnology/woocommerce-user-approval-plugin)

New WooCommerce customers can sign in only after the shop approves them. Useful for wholesale and members-only shops.

![Customers waiting for approval in the Users screen](screenshot/users.png)

## What it does

- **New customers wait.** They register from the My Account page, and read that their account is awaiting approval.
- **You get an email** with a link to the customer's profile.
- **You approve** from the profile, or several customers at once from the Users screen.
- **The customer gets an email** when the account is active.
- **You can change your mind**: remove the approval and the customer is signed out at once.

The block covers every login form, sessions already open, application passwords and the REST API. Administrators, shop managers and anyone else who works on the site are never blocked.

![The approval field in the user profile](screenshot/profile.png)

## Before you activate it

- **Customers you already have need approval too.** Select them in **Users** and choose **Approve customers** from the bulk actions. Each of them gets the approval email.
- **Customers you create from the dashboard** also start as waiting.
- **Accounts cannot be created at checkout** while the plugin is active, because WooCommerce would sign the customer in and accept the order right away.
- **Guests can still order** if your shop allows it. To sell to approved customers only, turn off guest checkout in **WooCommerce > Settings > Accounts & Privacy**.
- WooCommerce also sends its own "New account" email. Keep it on if WooCommerce generates the passwords: it carries the link to set one.

## Requirements

WordPress 6.5, WooCommerce and PHP 8.1 or later. Tested with WordPress 7.2, WooCommerce 11.4 and PHP 8.3, 8.4 and 8.5.

## Installation

1. Download this repository (**Code > Download ZIP**) and unpack it.
2. Copy the folder to `wp-content/plugins/`.
3. Activate the plugin. There are no settings.

## Changes in 2.0.0

Rewritten from scratch. **If you use version 1, update**: customers waiting for approval could still get in.

- Customers are stopped when they sign in, and told why. Before, they could sign in and use the API.
- An account created at checkout no longer skips the approval.
- Removing the approval ends the sessions already open.
- A shop manager who is also a customer is no longer locked out.
- Bulk actions in the Users screen.
- Approvals saved with version 1 are kept.

## Tests

`npm install && npm test` tries the plugin in a real WooCommerce shop, made for the occasion by [wp-dry-run](https://github.com/hmtechnology/wp-dry-run).

## License

[GPL-3.0](LICENSE). Made by [Nicola De Palma](https://github.com/hmtechnology).
