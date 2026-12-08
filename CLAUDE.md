# RiffKiller — инструкция для Claude

Сайт riffkiller.fun: онлайн-курс гитары по методу Riff DNA. Риффы нарезаны на части (shots), две камеры, замедление, лупы, табы, прогресс со звёздами. Владелец — Mike, он не разработчик: технические шаги объяснять полностью и по шагам. Отвечать по-русски, термины Riff DNA (Scan, Split, Isolate, Decode, Mutate, Call, Answer, Land, Reset, kill) — по-английски.

Этот файл не попадает на сайт: деплой пропускает все `*.md`.

## Riff Check (папка `riffcheck/`) — отдельный продукт
- Работа над Riff Check начинается с `riffcheck/context/README.md` и `riffcheck/context/STATE.md`, правила кода — `riffcheck/CLAUDE.md`, правила владельца для всех агентов — `riffcheck/context/PROTOCOL.md`. В конце сессии обновить `riffcheck/context/STATE.md` и `DEVLOG.md` в `main`. Над проектом по очереди работают Claude Code, Codex и ChatGPT; общая память — только этот репозиторий.
- Правила RiffKiller ниже к Riff Check не относятся, и наоборот.

## Стек и структура
- Статические HTML/JS/CSS без сборки + PHP API в `api/*.php`, общая логика в `config/*.php`.
- Данные только на сервере: `data/` (users.json, progress/, billing, подписки), `.env`, `assets/video/`. В git их нет, деплой их не трогает.
- Главные страницы: `index.html`/`app.html` (каталог), `practice.html`, `profile.html`, `collection.html`, `billing.html`, `admin/`. Юридические: `terms.html`, `privacy.html`, `consent.html` (EN + RU в одном файле, версия в `config/legal.php`).
- Ключевые модули: `js/rk-progress.js` (прогресс, звёзды, ранги, избранное, синхронизация с `api/progress.php`), `js/practice*.js`, `js/riff-dna.js`, `js/riff-gallery-card.js` (карточки + RKFavorites), `js/auth-manager.js` (вход, модалка, согласие), `config/billing.php` (подписки и оплата).

## Правила, которые легко нарушить
- **Кэш.** Любой изменённый JS/CSS требует новой версии `?v=` во всех HTML, которые его подключают (`grep -rl "file.js?v=" --include=*.html .`). Сами HTML-страницы nginx отдаёт с `Cache-Control: no-cache` (с 08.11.2026 ставит деплой, `ensure_html_no_cache` в `scripts/deploy-remote.sh`): раньше браузер держал старую страницу со старыми скриптами часами.
- **Переводы.** Интерфейс пишется на английском. Точные строки → `tools/i18n/strings.py` как (en, ru, es), строки с числами → regex в `tools/i18n/build.py` (RU_PATTERNS / ES_PATTERNS). Затем `python3 tools/i18n/build.py`, поднять `VERSION` в `js/i18n.js` и `js/i18n.js?v=` во всех страницах. Что не переводить — `translate="no"`. RU: kill = «добить», shot = «фрагмент»; ранги и этапы метода не переводятся.
- **Шрифты** свои (`css/fonts.css`, `assets/fonts/`). Не подключать Google Fonts и любые сторонние скрипты/трекеры без обновления `privacy.html` (иначе понадобится баннер cookie).
- **Регистрация** требует согласия (`consent: true` в `api/auth/email-register.php`); новые поля пользователя — через `config/user-store.php`.
- **UI-правила** шапки, модалки входа и профиля — в `.cursorrules` и `docs/AUTH_MODAL.md`, дизайн каталога — `docs/DESIGN_SYSTEM_RIFFS.md`.
- **Доступ к риффу** (`config/riff-access.php`): кроме цены (`isFree`) есть `lock` (`''` или `'soon'` — замок «Soon», рифф не открывается) и `dropKey` — ссылка для тизера `riffkiller.fun/drop/?r=<key>`: открывает один рифф целиком в режиме без навигации (`html.rk-drop`), считает переходы и регистрации в `data/drops.json`. Админ, вошедший в /admin/, получает в списке `adminView` и открывает всё. Ключи ссылок посетителям не отдаются.
- **Free vs Premium** (решение Mike 08.11.2026, правило — `docs/FREE_PREMIUM.md`): `isFree` — всем без аккаунта (Paranoid), `freeWithAccount` — после бесплатной регистрации (Black Dog), остальное Premium/Patreon $9. Новый рифф не бывает бесплатным в неделю выхода. Через 28 дней после `releasedAt` рифф на 7 дней бесплатен для зарегистрированных («Free this week»), сообщаем по паттерну Epic/Rocksmith: точная дата окончания, пара «сейчас / со следующей недели», что будет после, одно действие. Не менять уровни риффов без решения Mike.
- **Свои счётчики** (`config/site-stats.php`, `api/stats/event.php`, в браузере `rkCount()` из `js/auth-manager.js`): только суммы по дням в `data/stats/YYYY-MM-DD.json`, без cookie, IP и id; имена событий — из белого списка в `api/stats/event.php`. Новое событие — добавить туда префикс. Privacy (раздел cookies, `#counts`) это описывает; сторонние трекеры по-прежнему нельзя. Сводку снимает workflow **Funnel report** (push в ветку `stats/<имя>`, отчёт шифруется `tools/stats-report.pub.pem`, ключ — у Mike на Drive, см. документ проекта `claude/riffkiller-signups.md`).
- **Рассылка** (решение Mike 08.11.2026, правило — `docs/NEWSLETTER.md`): только отдельное согласие (своя галочка при регистрации, карточка для старых аккаунтов, один раз карточка в практике после новой звезды, профиль, `emails.html`), согласие с документами её не включает. Темы drops/headsup/community/offers; не больше 1 письма в день и 2 в неделю, из них кроме письма в день выхода — одно; отписка в один клик в каждом письме. Рифф с замком «Soon» и датой выхода открывается сам в 10:00 МСК, если готов, и письма уходят сами (`config/newsletter.php`, крон `riffkiller-newsletter`). Без пикселей; считаем своими счётчиками (`mail_*`). Старая «Отправить кампанию» выключена.
- **Регистрация** (с 08.11.2026): форма без имени (имя берётся из email), согласие — первым и обязательно для любого способа на вкладке Sign up; Google сверху кнопкой с подписью, во встроенных браузерах Instagram/Facebook вместо Google подсказка (`rkInAppBrowser()`); гостю после новой звезды раз в 20 часов предлагается сохранить звёзды (`askToSave` в `js/practice-progress.js`).
- **Разовые правки живых данных** (`data/` деплой не трогает) — миграцией в `config/data-migrate-cli.php`: деплой запускает её один раз, с копией файла в `data/backups/`.
- **Видео частей для телефонов** (`config/video-parts.php`): у каждой части риффа свой короткий ролик со звуком внутри (left / right / split), сервер строит их в фоне при сохранении риффа и при деплое; API отдаёт `partClips`, только пока ролики совпадают с камерами и временами частей. На телефоне зацикленная часть играет этим роликом (`video.loop`, один элемент — картинка и звук вместе); старая схема «немая камера + отдельный звук» на iPhone расходилась через несколько циклов.
- **Табы** риффов — только по регламенту `docs/TAB_AGENT.md`. Размер цифр живого таба один для всех риффов (`--tab-live-scale` в `css/riff-dna.css`), по нотам и бендам его не подбирать. Не перезапускать автосинхронизацию Black Dog: она откатит ручную правку части 10.

## Новые механики — сразу для всех риффов
- Любая новая механика (поле риффа, правило разбора, шкала) вводится так, чтобы работала и для всех следующих риффов: в админке, в проверке при сохранении (`config/riff-validation.php`), в инструментах агента (Riff media, `docs/TAB_AGENT.md`) и для уже сохранённых данных (миграция). Пример — сложность: `docs/RIFF_DIFFICULTY.md`.
- Роли частей ставятся по музыкальной логике (повторы = Repeat, обрыв перед возвратом = Reset), перед разметкой искать готовый разбор структуры риффа — `docs/TAB_AGENT.md`.

## Проверка
- `npm ci && npm test` — юнит и API-тесты (Node 22, PHP, ffmpeg). Должны проходить все.
- `npm run test:e2e` — Playwright. В облачной сессии: `CHROMIUM_BIN=$(ls -d /opt/pw-browsers/chromium_headless_shell-*/*/chrome-headless-shell) npm run test:e2e`.
- Изменения интерфейса проверять скриншотом в браузере (тестовый сайт: `tests/site-fixture.cjs` → `startSite()`).

## Деплой
- `main` = production. Рабочий процесс: ветка `claude/<тема>` → тесты → `git merge --no-ff` в `main` → push.
- Push в `main` запускает GitHub Actions «Deploy RiffKiller»: тесты → выкладка с бэкапом → проверка → откат при ошибке. Обычно 2–5 минут.
- После push сверять живые файлы: `curl -s -o /tmp/x "https://riffkiller.fun/<file>?x=$RANDOM" && cmp /tmp/x <file>`.
- Очередь деплоя без отмены: если выкладка не появилась за 15 минут, предыдущий запуск, скорее всего, завис — попросить Mike отменить его в GitHub → Actions.
- Сервер общий с другими проектами (ghost.riffkiller.fun, rechord.online, banners.rechord.online): трогать только RiffKiller. Секреты CLAUDE_DEPLOY_* в репозитории не перезаписывать.

## Секреты
Токены, ключи и пароли не писать в репозиторий, Notion, документы проекта и логи. Названия всех ключей — в `.env.example`, значения — только в `.env` на сервере. В claude.ai/code доступ к GitHub даёт Claude GitHub App (токен не нужен). В чатах проекта Cowork токен лежит в закрытом файле на Google Drive Mike («RiffKiller — токен GitHub для Claude (не передавать)»): Claude сам берёт его коннектором Drive в `~/.secrets/` и пушит, у Mike ничего не просит. Коннектор GitHub в Cowork только читает. Подробно — документ проекта `claude/riffkiller-dev-setup.md`.
- В облачной среде claude.ai/code домен riffkiller.fun должен быть в разрешённых (Network access → Custom), иначе живые файлы после деплоя не сверить.

## Где контекст
- Notion — главный источник: «RiffKiller — статус продукта и инфраструктура» (https://app.notion.com/p/407cd8b5343f81dba14fd1d04dc54c92). Каждое заметное изменение — короткой записью туда. Решения — в подпроект, изменения стратегии — в «Единую память проекта».
- Документы проекта Claude «Riff Killer»: `claude/riffkiller-start-here.md`, `claude/riffkiller-integrations.md`, `claude/riffkiller-dev-setup.md`.
- В In progress в Notion не больше трёх задач, у каждой одно следующее действие.

## VPS migration handoff

For this repository’s VPS migration and recovery, read the [private VPS recovery journal](https://github.com/mike-sabadash/ghostriff-deploy/issues/6) before changing deployment settings. Check the latest entry for ownership, approved scope, and verification results. Coordinate shared infrastructure changes in the journal and record the PR, checks, and outstanding work after each stage.
