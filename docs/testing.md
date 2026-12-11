# Тести й статичний аналіз

PHP на хості може не бути — усі команди нижче так само працюють через контейнер:

```bash
cd dev && docker compose exec php85 php vendor/bin/phpunit
```

## Запуск

```bash
php vendor/bin/phpunit                        # увесь набір
php vendor/bin/phpunit tests/Core/            # каталог
php vendor/bin/phpunit --filter TplModTest    # один клас

php vendor/bin/phpstan analyse                # статичний аналіз

dev/bin/smoke.sh                              # перевірка оточення; запускати з кореня
```

У `composer.json` **немає** скриптів `test`, `lint` чи `stan` — команди викликаються прямо.

## PHPUnit 13

Конфіг — `phpunit.xml`, набір — каталог `tests/`. Налаштування суворі й це навмисно:

```xml
failOnDeprecation="true"
failOnPhpunitDeprecation="true"
failOnNotice="true"
failOnWarning="true"
```

Тобто **`E_USER_DEPRECATED` валить тест**. Наслідок для повсякденної роботи: виклик
застарілого методу хелпера ([helpers.md](helpers.md#застарілі-методи)) або створення
`ServiceLocator` через `new` замість `getInstance()` — це не попередження, а падіння.

`tests/bootstrap.php` підключає автозавантажувач і `Okay/Core/config/constants.php`. Константи
потрібні саме там, бо дата-провайдери в PHPUnit 10+ **статичні** й виконуються ще до `setUp()`.

Що змінилось у 13 порівняно з тим, як писали раніше:

- анотації в докблоках не працюють — потрібні атрибути (`#[DataProvider]`, `#[Test]`);
- дата-провайдер має бути `public static`.

## Що покрито

142 тестових класи. Найбільші групи:

| Каталог | Класів | Про що |
| ------- | ------ | ------ |
| `tests/Core/` | 45 | Design і Smarty-плагіни, TemplateConfig, консоль, QueryFactory, DI-контейнер, модулі, сутності |
| `tests/Security/` | 45 | CSRF вітрини й адмінки, походження запиту, вхід і відновлення пароля, вибирач файлів, обхід шляхів, заголовки, куки й сесії, SVG, хендлери логу |
| `tests/TplMod/` | 7 | розбір і друк шаблонів, збіг анкерів `modifications` |
| `tests/Admin/` | 16 | контролери й помічники адмінки |
| `tests/Design/` | 6 | компіляція шаблонів тем і заборонені конструкції Smarty 5 |
| `tests/Modules/`, `tests/Helpers/`, `tests/Seo/`, `tests/Entities/`, `tests/Requests/` | 23 | решта |

### Тести-запобіжники

Частина тестів існує не для перевірки логіки, а щоб конкретна тиха поломка не повернулась.
Знати про них варто, бо саме вони падають при, здавалося б, нешкідливій правці:

| Тест | Що не дає зробити |
| ---- | ----------------- |
| `Design/TemplateCompileTest` | зламати компіляцію будь-якого шаблону теми чи адмінки |
| `Design/NoCrossScopeFunctionVariableTest` | покладатись на витік змінної з `{function}` — у Smarty 5 його немає |
| `Design/NoByReferenceModifiersTest` | `reset`, `key`, `next`, `prev`, `end` у шаблоні |
| `Design/NoPluginTagInFunctionPositionTest` | писати тег-модифікатор у позиції виклику: `{date('Y-m-d')}` |
| `TplMod/ThemeTemplatesTplModTest` | додати в шаблон конструкцію, на якій `TplMod` обрізає файл |
| `TplMod/BundledModificationsTest` | правкою теми чи шаблонів адмінки знерухомити анкер `modifications` вбудованого модуля |
| `Core/DesignCompileDirTest` | повернути мовчазний `mkdir()` каталогу компіляції — без нього не рендериться жодна сторінка |
| `Admin/ThemeAdminDirCopyTest` | зробити копію теми, яка вдає успіх і перемикає вітрину на недокопійований каталог |
| `Core/SmartyPlugins/PluginSignatureTest` | типізувати обʼєкт шаблону в плагіні |
| `Security/DeliveryPriceFromFormTest` | модулю доставки взяти ціну доставки з форми кошика чи ставити її чужим способам доставки ([modules/delivery-price.md](modules/delivery-price.md)) |
| `Helpers/DeliveryPriceGuardTest` | пропустити в замовлення від'ємну чи нечислову ціну доставки від модуля |
| `Core/Console/CommandNamesTest` | лишити команду без `#[AsCommand]` — це кладе весь `./ok` |
| `Core/QueryFactory/NoPositionalBindsTest` | позиційні `?` у `where()`, яких aura 3 не вміє |
| `Security/SuperglobalPrintEscapingTest` | надрукувати в шаблоні адмінки, теми чи модуля `$smarty.get`, `request`, `server`, `post` чи `cookies` без `\|escape` або `\|intval`. Виняток — голий `{$smarty.get.return}`: його чистить `backend/index.php` (`Security/BackendReturnUrlTest`). Сам сканер перевіряє `testScannerSeesRawPrint`. Контроль: зняти `\|escape` з `{$smarty.server.HTTP_HOST}` в `auth.tpl` — падає |
| `Security/NoDatabaseChangeTest`, `Security/UpgradeNotesTest` | розійтись зі станом, зафіксованим ітерацією безпеки |
| `Entities/FeaturesValuesExistenceTest` | змінити форму запиту режиму існування у `FeaturesValuesEntity::find()`: другий підзапит, джойн `pf`/`p`/`pc` поряд із підзапитом, склеєні замість bind значення, bind-імена зі спільним префіксом, режим попри блокер чи модульний фільтр, або фасет малої категорії (видимих товарів менше `EXISTENCE_MIN_VISIBLE_PRODUCTS`) поза старим шляхом; умову наявності варіантів у підзапиті |
| `Entities/FeaturesValuesExistenceDatabaseTest` | розійтись результатом режиму існування зі старим шляхом на MariaDB: невидимий товар, `stock = 0`/`NULL`, осиротілий `pf`, умови, які виконує не той самий товар, властивість у двох дочірніх категоріях, мала й велика категорія. Без бази тест пропускається, тож запускати на стенді й дивитись `Skipped: 0` |
| `Entities/FeaturesValuesJoinsTest` | додати фільтр, що читає `pf.`/`p.`, не вписавши його в блокери режиму існування й не зробивши його умовою підзапиту: у режимі існування цих аліасів немає, і запит мовчки падає в лог |
| `Entities/FeaturesValuesBrandSubqueryTest` | зняти `DISTINCT` у підзапиті `filter__brand` там, де зовнішню вибірку роздув джойн `pf`, або лишити його там, де не роздув |
| `Entities/FeaturesBrandSubqueryTest` | повернути `DISTINCT` у підзапит `filter__brand` у `FeaturesEntity` — блок фільтрів лишиться правильним, лише повільнішим |
| `Core/DynamicJsPageIsolationTest` | повернути спільний на всю сесію слот змінних `scripts.tpl`, перестати скидати знімок на візиті або знову класти в нього `keyword` — блок фільтрів підміниться чужим, прапорець форми застрягне, а живий пошук витіснить знімки сторінок |
| `Entities/SchemaMatchesEntitiesTest` | оголосити сутності поле, якого немає ні в `okay_clean.sql`, ні в core-міграціях форку — свіжий стенд народиться з відсталою схемою, а сторінка мовчки віддасть порожній список |
| `Security/ManagerSessionsEnforcedTest` | додати вхід, що стартує бекендову сесію без `ManagerSessions::enforce()` або читає `$_SESSION['admin']` раніше, — відкликана сесія там житиме далі; прибрати валідатор вітрини з `container.php` |
| `Admin/PaymentSecretSettingTemplateTest`, `Admin/Helpers/BackendPaymentsHelperSecretTest` | надрукувати збережений `secret` платіжного модуля в HTML адмінки або зберегти спосіб оплати без злиття — порожнє поле секрету стерло б ключ |

Причини кожного описані в докблоці самого тесту — там же історія, чому він з'явився.

### Набір перевірений мутацією

Кожен із **79 класів**, що існували на момент тієї перевірки, пройшов мутацію: у код чи артефакт вносилась саме та поломка, яку тест
обіцяє ловити. Усі падають — декоративних тестів у наборі немає.

Якщо повторюєте таку перевірку, мутація має змінювати **спостережувану** поведінку і бити
саме в те, що тест обіцяє. `SessionNames::isValidSessionId` можна зробити завжди-істинним, і
`SessionNamesTest` не помітить — сесії з підробленим ідентифікатором усе одно немає, назовні
нічого не змінилось.

### Твердження про ім'я — цілим словом

`assertStringContainsString('ClassName', $source)` проходить і після перейменування класу, бо
довше ім'я **містить** старе. `\b` не рятує: у `X-Frame-Options-ZZ` межа слова після
`Options` є, дефіс — не символ слова. Кордон має забороняти й дефіс:

```php
$this->assertMatchesRegularExpression('~(?<![\w-])AdminRecoveryToken(?![\w-])~', $source);
```

### Межа жанру

Статичний вартовий бачить, що виклик **є**, але не те, що він **робить**: `AdminLogoutTest`
проходить, навіть якщо зробити `destroyBackend()` порожнім. Такі місця закриваються лише
поведінковими тестами.

## PHPStan

Конфіг — `phpstan.neon`, рівень **5**, аналізуються `Okay` і `backend` (не `tests`). Легасі
зафіксоване в `phpstan-baseline.neon` (947 записів) — новий код перевіряється по-справжньому,
прогін має бути порожнім.

```bash
php vendor/bin/phpstan analyse
```

### Baseline прив'язаний до стану дерева

`reportUnmatchedIgnoredErrors: false` гасить запис, який більше ні на що не вказує, — правка,
що зсуває рядки у вже описаному файлі, не має вимагати редагування конфіга.

Зворотний бік цим **не** покривається: нова помилка в описаному файлі або перевищення записаної
кількості — це звичайні помилки, і прогін впаде. Тому після злиття гілок, які правлять уже описані
файли, baseline треба перегенерувати:

```bash
php vendor/bin/phpstan analyse --generate-baseline
```

### Локально зелено ≠ зелено в CI

У раннері GitHub встановлені розширення, яких немає в нашому образі — зокрема `imagick`. PHPStan
із завантаженим розширенням бере справжню рефлексію, без нього — власний стаб, і значення констант
різняться. Запис baseline, що містить таке значення в тексті повідомлення, збігається локально й не
збігається в CI.

Одного разу це приховало справжній дефект. Шукати такі міни так:

```bash
grep -n "[0-9] given" phpstan-baseline.neon
```

Записи з символічними іменами (`PhoneNumberFormat::E164`) безпечні; небезпечні ті, де стоїть
числове значення константи розширення. Після злиття дивіться на статус прогону, а не лише на
локальний:

```bash
gh run list --repo devSviat/OkayCMS-Fork --branch main --limit 5 --json name,conclusion,headSha
```

Друга міна тієї ж родини — база. У CI-джобі PHPUnit її немає, а
`Okay\Core\QueryFactory\AbstractQuery` у конструкторі бере `Database` через `ServiceLocator` і
одразу конектиться. Тобто досить **створити** `$queryFactory->newSelect()`, навіть не виконуючи
запит: локально зелено, у CI `PDOException`. Вибірки для юніт-тесту будуйте голою
`Aura\SqlQuery\QueryFactory` — усі потрібні методи є в ній самій, а сутності всередині фільтрів
працюють із будь-яким `SelectInterface`. Перевіряти зручно на **паузі** контейнера бази: правильний
тест проходить за мілісекунди, а той, що тягне PDO, висить до таймауту, бо на паузі з'єднання не
відпадає з помилкою.

## Застаріле в PHP і бібліотеках

PHPStan підключає `phpstan/phpstan-deprecation-rules`: виклик функції, методу, константи чи класу з
позначкою `@deprecated` (у PHP чи в залежності, як `Monolog\Logger::DEBUG`) валить аналіз. Застарілі
конструкції самої мови — неявний nullable, оператор backtick — PHPStan ловить і
без розширення: нижню межу він бере з `composer.json` (`^8.5`).

Джоба CI `lint` додатково проганяє `php -l` на 8.5 і 8.6 по кожному файлу репозиторію, зокрема `tests/` і
`ok`, яких PHPStan не аналізує. Будь-який рядок, крім «No syntax errors», валить збірку.

PHPCompatibility тут немає: стабільна 9.3.5 не знає PHP 8.x і на коді з навмисними застарілими
конструкціями 8.4/8.5 не знаходила жодної.

## Rector

`rector.php` — 19 правил, лише синтаксис: `array()` → `[]`, `strpos() !== false` → `str_contains()`,
`isset() ? :` → `??`, стрілкові функції, `'intval'` → `intval(...)` тощо. CI запускає
`vendor/bin/rector process --dry-run`: код, який правила змінили б, валить збірку. Виправити —
`php vendor/bin/rector process`.

Правила перелічено явно, а не наборами `withPhpSets()`: новий реліз Rector доповнює набори, і в CI
мовчки з'явилось би неперевірене правило. Сигнатур, видимості й типів властивостей жодне з них не
міняє — модулі наслідують класи ядра (`IndexAdmin`, `Entity`, хелпери) і перевизначають їхні методи.

Свідомо не ввімкнено, бо ламає тут конкретне:

| Правило | Що ламає |
| --- | --- |
| `typeDeclarations` на `public`/`protected` | модуль, що перевизначає метод без типу (Redis перевизначає 9 хелперів) |
| `ClassPropertyAssignToConstructorPromotion` | додає типи властивостям → `TypeError`, де пишуть в обхід конструктора |
| `RemoveUnusedPrivateProperty` | `Entity` читає властивості через reflection (`TranslationsEntity::$templateOnly`) |
| `RemoveUnusedConstructorParam` | DI передає аргументи конструктора явним списком |
| `ChangeSwitchToMatch` | `match` порівнює строго і кидає `UnhandledMatchError` |
| `ArrayToFirstClassCallable` | Smarty бере ім'я фільтра з callable-масиву; замикання лишається без імені |
| `SafeDeclareStrictTypes` | міняє приведення скалярів у кожному виклику з файлу |

`backend/design` (сторонній файловий менеджер) у `skip`. Модулі Sviat, що мають власний репозиторій,
проходять ці правила там і приходять уже пройденими.

## `dev/bin/smoke.sh`

Перевірка того, що локальне оточення справді піднялось: чекає, поки сервіси з healthcheck
стануть `healthy`, і далі перевіряє відповіді вітрини й адмінки.

Дивитись треба на **код виходу**, а не на текст: під `debug_mode` фатальна помилка друкується
в тіло сторінки, а HTTP-статус лишається 200
([configuration.md](configuration.md#пастка-фатал-під-debug_mode-віддає-http-200)) — тому
серед перевірок є окрема на витік PHP-діагностики в тіло.

Запускати з кореня репозиторію; `sleep` перед ним не потрібен — скрипт чекає сам.

## Що робить CI

`.github/workflows/ci.yml` — на кожен PR:

| Крок | Що перевіряє |
| ---- | ------------ |
| `composer validate --strict` | коректність `composer.json` |
| `composer audit --locked` | вразливості в залежностях; `--abandoned=report`, тобто покинутий пакет не валить збірку |
| `vendor/bin/phpunit` | тести на 8.5 і 8.6 |
| `vendor/bin/phpstan analyse` | статичний аналіз, окремою джобою на 8.5 |
| `vendor/bin/rector process --dry-run` | синтаксис, який `rector.php` уже прибрав, у тій самій джобі |
| `php -l` по всіх файлах | застаріле під час компіляції, на 8.5 і 8.6 |
| `gitleaks detect` | секрети по **всій** історії |

Розібрані вручну спрацювання Gitleaks перелічені у `.gitleaksignore` поіменно — не звуженням
області сканування, інакше новий секрет у тих самих файлах теж лишився б непоміченим.

`.github/workflows/docker-security.yml` — Trivy по зібраних прод-образах; на PR не запускається,
лише на push у `main` і за розкладом.

## Перед PR

```bash
cd dev && docker compose exec php85 php vendor/bin/phpunit
cd dev && docker compose exec php85 php vendor/bin/phpstan analyse
dev/bin/smoke.sh
```

Після злиття — перевірте, що прогін у CI зелений: локальний і CI-прогін не еквівалентні, див.
розділ про PHPStan вище.
