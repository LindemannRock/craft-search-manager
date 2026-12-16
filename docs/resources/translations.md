# Translations

Search Manager's Control Panel ships translated into 12 languages — switch your language in Craft and the plugin's UI follows automatically, no extra setup required. Need different wording for any string? You can override it without touching the plugin's files.

## Supported languages

| Language | Code |
|----------|------|
| English | `en` |
| German | `de` |
| French | `fr` |
| Dutch | `nl` |
| Spanish | `es` |
| Arabic | `ar` |
| Italian | `it` |
| Portuguese | `pt` |
| Japanese | `ja` |
| Swedish | `sv` |
| Danish | `da` |
| Norwegian Bokmål | `nb` (also `no`) |

Choose **Norwegian Bokmål** in your Craft account. For custom wording in the control panel, use `translations/nb/search-manager.php`. Sites using `nb-NO` also fall back to `nb`. Existing `no` and `no-NO` sites keep their `no` overrides. Nynorsk (`nn`) is a separate language.

## Overriding translations

You can override any translation string by creating a static translation file in your project:

```
translations/
└── de/
    └── search-manager.php
```

The file returns only the strings you want to replace:

```php
<?php

return [
    'Settings' => 'Konfiguration',  // Override the default "Einstellungen"
];
```

Only the keys you include in your override file will be replaced — all other strings will use the plugin's built-in translations.

See [Craft's Static Translation Strings](https://craftcms.com/docs/5.x/system/sites.html#static-message-translations) for more details.

### Using Translation Manager

If you have [Translation Manager](https://github.com/LindemannRock/craft-translation-manager) installed, you can override translations directly from the Control Panel:

1. Add a new translation category using the plugin handle (`search-manager`)
2. Edit translations through the Translation Manager interface

Available languages are based on the site languages active in your Craft installation.

## Contributing translations

If you find a translation error or want to improve a translation, please [open an issue](https://github.com/LindemannRock/craft-search-manager/issues) with:

- The language affected
- The current (incorrect) string
- Your suggested correction
