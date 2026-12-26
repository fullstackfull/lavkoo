# نقطة الأساس (Baseline)

ما يُختبر بالضبط، وكيف يُستعاد. الأرقام نفسها في [`baseline.json`](baseline.json)، ويكتبها `scripts/validation/baseline.php`.

| المستودع | الفرع | Commit SHA | إصدار التطبيق |
| --- | --- | --- | --- |
| lavkoo | `claude/system-validation` | `7a4ad6ea46d5c27e43d2270160460ebcbdfa2333` | |
| lavkooapp (العميل) | `claude/system-validation` | `02e28416fe12e79198e477fbe2bb476d43c174e5` | 16.2.1+49 |
| lavkooappseller (البائع) | `claude/system-validation` | `3d2bc48839e55b267bb8e1300fac5f10427f8b5a` | 16.2.2+7 |

| العقد بين الخادم والتطبيقين | الإصدار |
| --- | --- |
| Theme payload `schema_version` | 1 |
| Theme engine | 3 |
| Theme experience (`docs/theme-v2/experience-contract.json`) | 2 |
| Theme file (export and import) | 1 |
| Platform admin `api/platform-admin/v1` | 1 |

## الاستعادة

لا يُعاد كتابة أي تاريخ. الاستعادة نسخة جديدة من الـ commit نفسه:

```sh
git -C lavkoo          worktree add ../lavkoo-baseline          7a4ad6ea46d5c27e43d2270160460ebcbdfa2333
git -C lavkooapp       worktree add ../lavkooapp-baseline       02e28416fe12e79198e477fbe2bb476d43c174e5
git -C lavkooappseller worktree add ../lavkooappseller-baseline 3d2bc48839e55b267bb8e1300fac5f10427f8b5a
```

ثم `composer install` في الأول، و`flutter pub get --enforce-lockfile` في التطبيقين. لا تُستعمل قاعدة الإنتاج أبدًا. لا يمكن بناء قاعدة الاختبار من المستودع وحده بأمر `php artisan migrate`: الملف `installation/backup/database.sql` الذي تذكره `CLAUDE.md` غير موجود فيه، وجداول كثيرة بلا migration، ولذلك تُبنى من بيئة الاختبار المعزولة (`scripts/staging-world` في فرع عالم الاختبار).

للرجوع عن تغيير نُشر على الفرع: `git revert`، ولا يُستعمل force push.
