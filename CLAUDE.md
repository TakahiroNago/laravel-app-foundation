# laravel-app-foundation

Laravel 向けの Composer パッケージ。テストは Pest と Orchestra Testbench で動かす。

## 検証

- `composer lint`: Pint のチェックのみ(`pint --test`)。修正するときは `vendor/bin/pint`。
- `composer test`: Pest を実行する。

CI(`.github/workflows/ci.yml`)はこの 2 つを実行する。
