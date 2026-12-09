# Testing

Install [DDEV](https://docs.ddev.com/en/stable/users/install/ddev-installation/) and a supported Docker provider. Run these commands from the Forest checkout:

```sh
ddev test
ddev test --filter='boots Forest'
ddev test --suite=all
ddev test --order-by=random --random-order-seed=42
```

Each run creates a clean Craft application, installs this checkout through Composer and runs Pest. You don't need a separate Craft site, host PHP or an environment file. Results are in `.cache/verbb-tests/result.json` and `.cache/verbb-tests/latest.log`.

Run the PHP 8.2 lanes with:

```sh
ddev test-matrix minimum --update-lock
ddev test-matrix current --update-lock
```
