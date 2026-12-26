# The index of the products of a market, at 208,000 products

The best of three runs on MariaDB 10.11, 160 shops and 8 categories, with the index and with the same statement told to ignore it.

| Question | Eight markets, with | without | All products Saudi, with | without |
|---|---:|---:|---:|---:|
| The products of a shop | 0.6 ms | 0.6 ms | 0.5 ms | 0.5 ms |
| How many a shop has | 4.4 ms | 1.8 ms | 4.2 ms | 2.0 ms |
| The products of a category | 0.5 ms | 1,131 ms | 0.6 ms | 0.6 ms |
| How many a category has | 711 ms | 637 ms | 762 ms | 656 ms |
| The newest products | 0.4 ms | 810 ms | 0.4 ms | 0.3 ms |
| How many are on sale | 4.3 ms | 668 ms | 37 ms | 591 ms |
| Sorted by price | 61 ms | 727 ms | 1,113 ms | 670 ms |

`2026_11_25_100000_add_storefront_country_to_products` tells of a (country, id) index that made the lists of a shop and of a category 5 to 15 times
slower. This index is another one and the lists did not become slower. While every product is Saudi, sorting all of them by price costs more with it.
