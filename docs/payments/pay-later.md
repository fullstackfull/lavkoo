# Paying later: Tabby, Tamara, deema, Madfu and Taly

The part "Paying later" of [PROGRAM.md](PROGRAM.md). Everything ships off in every shop.

## What stands

| Ability | Where | How far |
|---|---|---|
| What may be shown under a price: a contract | `app/Services/Payments/Bnpl/Plans`, tag `payments.plans` | built |

## For the part "Plans under the price"

`PlanSources::of($gateway)?->under(new PriceShown(...))` answers a `ProviderPlan` (figures the provider gave), a `ProviderWidget` (public inputs of its own widget) or null (show nothing). Ask only for gateways `RoutesPayments::decide()` offers, with the account it chose opened by `MerchantAccounts::open()`. Where `asksTheProvider()` is true, never ask while a page is being built.

## Next

The sources of the contract for Tabby, Tamara, deema and Taly, then the connectors and the register of abilities.
