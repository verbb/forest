# Installation & Setup
You can install Forest via the plugin store, or through Composer.

## Craft Plugin Store
To install **Forest**, navigate to the _Plugin Store_ section of your Craft control panel, search for `Forest`, and click the _Install_ button.

## Composer
You can also add the package to your project using Composer and the command line.

1. Open your terminal and go to your Craft project:
```shell
cd /path/to/project
```

2. Then tell Composer to require the plugin, and Craft to install it:
```shell
composer require verbb/forest && php craft plugin/install forest
```

## First Steps
Forest has no settings screen. Once it's installed, its functions, filters and tests are available in every Twig template on your site. To check, add this line to any template and load the page:

```twig
{{ 'forest is installed' | headline_case }}
```

The page shows “Forest Is Installed”. [Usage](../feature-tour/usage.md) explains how Forest's names work in templates and what to do when another plugin uses the same name. The Template Guides cover each kind of task, from [Strings](../template-guides/strings.md) to [Phone Numbers](../template-guides/phone-numbers.md), and [Configuration](configuration.md) lists the optional settings.
