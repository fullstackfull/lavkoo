# Design references

What the owner showed as the level to reach on 27 December 2026, what was read in each reference, what LAVKOO took from it and under which terms. Read this before drawing a new screen, a chart or a movement in any of the three projects (`lavkoo`, `lavkooapp`, `lavkooappseller`); then use what is already in the library instead of drawing it again (`../design-system/README.md`).

The references are a **level, not a pattern to copy**. No word, logo, picture, layout or file of anybody else is in the product. What LAVKOO has is drawn for LAVKOO.

## The six pictures

They belong to the designers who made them. They are kept small, as a reminder for whoever works here, and are not part of the product: nothing on the website, in the panels or in the apps loads them, and no deployment package carries `docs/`.

| Picture | What was learnt from it | What was left there |
|---|---|---|
| ![](pictures/1-stockify-lime-notched.webp) **1. A dark board with one bright colour** | A card with a corner cut out for a round button, so that the action belongs to the card. One card in the accent colour among quiet ones. Dots and hatching instead of flat fills. Large light figures. A label on a pin on the chosen column | The lime green, the black, the English capitals |
| ![](pictures/2-dark-copper-bento.webp) **2. A dense dark board** | Cells of different sizes. A skyline of thin spikes with a part of the time chosen under it. A map of hours with hatched cells. Photographs of goods as tiles of different sizes. A small line inside each figure | The orange and brown, the tiny grey text |
| ![](pictures/3-adminflux-orders-side-panel.webp) **3. Orders with a panel beside them** | The chosen row stays marked while its order opens beside the table: customer, goods with photographs, amounts, what to do next. Filters as chips above the table | The look of a ready-made panel |
| ![](pictures/4-phone-glow-glass-nav.webp) **4. A phone in the evening** | A bar at the bottom that floats, with a round button for where you are. Bars inside bars. Light where something matters. A line from the warehouse to the customer | Orange light everywhere |
| ![](pictures/5-fxcom-light-hatch.webp) **5. A light board with hatching** | Hatched parts that can be told apart without colour. Circles that overlap to compare sizes. Cards that overlap the edge of the frame | The lime green, columns without figures |
| ![](pictures/6-webpulse-kpi-strip.webp) **6. One strip of figures** | The figures of the day in one strip with lines between them, not in four boxes. A line that fades at its ends. Small bars inside the rows of a table | The orange, the world map without data |

## The links

`Read` says what could be opened on 27 December 2026. `Terms` quotes the licence. `Taken` says what is in LAVKOO now.

### Libraries that are in the product

This says what is really in the repository, not what was once planned.

| Library | Terms | Taken |
|---|---|---|
| [Lucide](https://lucide.dev/) | "ISC License Copyright (c) 2026 Lucide Icons and Contributors"; the icons that come from Feather are "The MIT License (MIT) Copyright (c) 2013-present Cole Bemis". Both texts are shipped in `public/assets/lavkoo/LICENSE-Lucide.txt` | The line icons of the shop (`resources/assets/lavkoo/_icons.scss`), not those of the panels |
| Tajawal and Montserrat | SIL Open Font License 1.1, shipped beside the files in `public/assets/lavkoo/fonts` | The official type. Montserrat in one file with every weight from 100 to 900, for figures and Latin words; Tajawal in 400, 500, 700 and, for Arabic, 800. There is no light Tajawal |

### Looked at for this work and not in the product

| Library | Read | Terms | Instead |
|---|---|---|---|
| [Apache ECharts](https://echarts.apache.org/examples/en/index.html), and its [bar race](https://echarts.apache.org/handbook/en/how-to/chart-types/bar/bar-race/) | yes | Apache License 2.0 | Every drawing of the panels is LAVKOO's own SVG, made by `resources/assets/lavkoo-panels/charts.js`: they mirror themselves for Arabic, take their colours from the tokens and are read by a screen reader, in a small part of the size. From the bar race came the idea of a list that puts itself in order while its values grow (`rearrange`) |
| [Motion](https://motion.dev/) | yes | "The MIT License (MIT) Copyright (c) 2024 Motion B.V." | Springs and shared movements are `resources/assets/lavkoo-panels/motion.js`, written for the panels |
| ApexCharts | it was in the panels before | MIT | Taken out of both panels, their charts are drawn by `charts.js`. One copy is left in `public/assets/front-end/auction`, for the pages of the add-on Auction, whose code is not in this repository |

The line icons of the panels are drawn for LAVKOO in one hand and stand in `resources/views/components/k/icon.blade.php`.

### References whose idea was used and whose code was not

| Reference | Read | Terms | Idea |
|---|---|---|---|
| [React Bits](https://reactbits.dev/), [its code](https://github.com/DavidHDev/react-bits) | yes, the site and the repository | "MIT + Commons Clause License Condition v1.0 … so long as you do not sell, sublicense, or redistribute the components themselves-whether alone, in a bundle, or as a ported version." This repository can be read by anybody, so **no component of it is ported here**. A second, paid collection ("Pro") was not opened | A gauge whose liquid moves, a heart that beats once, a row that is swiped, a button that flies to the bag |
| [Magic UI](https://magicui.design/), its [number ticker](https://magicui.design/docs/components/number-ticker) and [animated list](https://magicui.design/docs/components/animated-list) | yes, the site and the repository | "MIT License Copyright (c) Magic UI". Its paid templates ("Pro") were not opened | Figures that run to their value, a list that makes room for what is new |
| [Motion Primitives](https://motion-primitives.com/) | yes, the site and the repository | "MIT License Copyright (c) 2024 ibelick" | Digits that roll each on its own, a panel that grows out of its button |
| [Motion: smooth tabs](https://motion.dev/examples/react-smooth-tabs) | the page; its code is sold ("Motion+") and was not opened | paid | A marker that slides to the chosen tab |
| [Motion: shared layout animation](https://motion.dev/examples/react-shared-layout-animation), [examples](https://motion.dev/examples) | yes | free example | The same thing travels from the list to the detail |
| [shadcn/ui](https://ui.shadcn.com/) | yes | MIT | How the states of a control are named; the parts themselves are for React |
| [Recharts](https://recharts.github.io/) | yes | MIT | Not chosen: it needs React |
| [Rive](https://rive.app/), its [marketplace](https://rive.app/marketplace/), [animated icons](https://rive.app/marketplace/1298-2487-animated-icon-set-1-color/), [delivery options](https://rive.app/marketplace/23165-43980-target-express-option-animations/) | yes | both files "CC BY"; the second one is drawn for another shop's brand | Icons with a resting and a chosen state, a delivery that is told by a small scene. The scenes here are LAVKOO's own |
| [LottieFiles](https://lottiefiles.com/), its [order success](https://lottiefiles.com/free-animation/order-success-7JeJZcsVDY) and [shopping cart](https://lottiefiles.com/free-animation/shopping-cart-myGCH8jV7T) | yes | "Lottie Simple License (FL 9.13.21)": free for commercial use, and what is changed must keep the same licence | A clear moment when the order is done. LAVKOO's moment is two rings that close into each other |
| [Mobbin](https://mobbin.com/) | the first page; the screens need an account | paid | nothing |

### References that could not be read

| Reference | Why |
|---|---|
| Dribbble: [e-commerce dashboards](https://dribbble.com/search/ecommerce-dashboard), [mobile dashboard animation](https://dribbble.com/search/mobile-dashboard-animation), [SaaS dashboard and mobile app](https://dribbble.com/shots/27722254-SaaS-Dashboard-Mobile-App), [skincare app](https://dribbble.com/shots/27217326-Skincare-Ecommerce-Mobile-App-Design), [Stockify](https://dribbble.com/shots/26201730-Stockify-AI-Ecommerce-Dashboard-Animation), [Metrics](https://dribbble.com/shots/23629629-Metrics-Sales-Saas-Dashboard-Animation), [WebPulse](https://dribbble.com/shots/27621400-WebPulse-SaaS-Analytics-Dashboard-UI-Animation), [e-commerce dashboard](https://dribbble.com/shots/24757408-E-commerce-Dashboard), [analytics chart](https://dribbble.com/shots/27072221-Motion-UI-Analytics-Chart-Animated-Dashboard-Interactive-UI), [data visualisation](https://dribbble.com/shots/26816540-Analytics-Dashboard-UI-Data-Visualization-Animated-Components) | The site asks a visitor to prove to be a person and gives an automatic reader an empty page. That was respected. The six pictures above stand for them |

## Rules for the next reference

1. Read the licence first and quote it here. Paid work is not used without the owner's approval.
2. This repository is public. A licence that forbids passing the components on, also when they are ported, means: take the idea, write your own.
3. Shipped code of others keeps its licence text beside it and stands in the first table with its version.
4. Say what was left out. A reference that was only looked at is not in the product.
