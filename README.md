# flagship-for-prestashop

PrestaShop module that allows you to ship with FlagShip. We strongly recommend you to use the latest version of PrestaShop.


NOTE: FlagShip for Prestashop requires you to increase PHP upload_max_filesize to at least 3M. This can be done in your php.ini. Based on your server, the location of this file may vary. For apache, the file can be found at /etc/php/apache2/php.ini. For nginx, it is at /etc/php/7.4/fpm/php.ini

# Requirements

FlagShip 2.x requires PHP 8.0 or newer with cURL, JSON and OpenSSL with AES-256-GCM support, plus a compatible PrestaShop installation. Use a PHP version supported by your PrestaShop release. The module uses PrestaShop's database, logging and Smarty services and the bundled FlagShip API client. No separate Composer installation is required.

| Prestashop     | PHP  | Flagship-for-prestshop |
|----------------|----- |------------------------|
| 1.7.x          | 7.4  | 1.0.x                  |
| 8.0.x          | 8.0  | 1.0.x                  |
| 8.2.x          | 8.0  | 2.0.x                  |
| 9.0.x          | 8.1+ | 2.0.x                  |

# Compatibility and support

Compatible with PrestaShop 1.7.x, Prestashop 8 and Prestashop 9. In case of any issues, please send an email to developers@flagshipcompany.com


# Installation

## Module Upload

Login to PrestaShop Admin

Modules > Module Manager > Upload a module (top right)

Upload `flagshipshipping.zip` from this repository.


## Manual
Extract `flagshipshipping.zip` into your shop's `modules/` directory. The archive already contains the `flagshipshipping/` folder.

```sh
unzip flagshipshipping.zip -d /path/to/prestashop/modules/
```

Login to PrestaShop Admin.

Navigate to Modules > Module Catalog

Search for Flagship and click on install.

## Upgrading

Replace all module files, including the two retired entry points, and clear the PrestaShop cache. Shipment changes and box deletion now go through the AdminFlagshipShipping controller. Employees need access to that controller and permission to edit orders or configure the module, respectively.

### Credentials and logs

New and rotated API tokens use OpenSSL AES-256-GCM. Sodium is optional. To migrate an existing Sodium-encrypted token, save the FlagShip settings once in each applicable shop scope while Sodium is still available. If Sodium has already been removed, re-enter the token and save before using FlagShip. Unreadable encrypted tokens are never sent to the API. Existing plaintext tokens continue to work and are encrypted on the next successful save.

Keep the PrestaShop cookie key secure and backed up separately from the database. If that key changes, re-enter the API token.

Leave the password field blank to retain the existing token. To rotate it, enter the new token, save and verify the configuration before revoking the old token with FlagShip. Switching between live and test requires a token for the selected environment.

The module records API failures in PrestaShop logs using only the operation and HTTP status. Restrict log access and apply your retention policy to any older `var/logs/flagship.log` files, which may contain customer data.

### Input requirements

Use positive whole numbers for box dimensions and weights between 0.01 and 99.99 in the configured units. The maximum weight must cover the box weight. Handling fees and percentage markups accept nonnegative numbers with up to two decimal places.

## Building the release ZIP

Run `python3 scripts/package.py` from a Git checkout after adding any new module files to Git. The builder uses the Python standard library and packages the working copies of tracked module files. Commit the rebuilt ZIP with source changes. GitHub Actions checks for exposed secrets, PHP syntax errors and differences between the committed ZIP and a fresh build.

# Usage

Make sure store address is set. To set this,

Login to PrestaShop Admin > Configure > Shop Parameters > Contact > Select Stores Tab > Scroll down to Contact details and save address.

![Image of Contact Details](https://github.com/flagshipcompany/flagship-for-prestashop/blob/master/docs/images/contact.png)

Configure the module. Set API token, markup percentage and handling fee. Add dimensions for shipping boxes here.

![Image of Configuration](https://github.com/flagshipcompany/flagship-for-prestashop/blob/master/docs/images/configuration.png)

Customer can select the shipping method.

![Image of Rates](https://github.com/flagshipcompany/flagship-for-prestashop/blob/master/docs/images/rates.png)

Admin gets an option to Send orders to FlagShip.


To change the transit time for a carrier
![Image of Edit Carrier](https://github.com/flagshipcompany/flagship-for-prestashop/blob/master/docs/images/editCarrier.jpg)

![Image of Transit Time](https://github.com/flagshipcompany/flagship-for-prestashop/blob/master/docs/images/editCarrierTransitTime.jpg)

![Image of Transit Time Changed](https://github.com/flagshipcompany/flagship-for-prestashop/blob/master/docs/images/editCarrierTransitTimeChanged.jpg)
