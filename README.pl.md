# Laravel DHL Express

[![tests](https://github.com/beziworld/laravel-dhl-express/actions/workflows/tests.yml/badge.svg)](https://github.com/beziworld/laravel-dhl-express/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/beziworld/laravel-dhl-express.svg)](https://packagist.org/packages/beziworld/laravel-dhl-express)
[![License](https://img.shields.io/packagist/l/beziworld/laravel-dhl-express.svg)](LICENSE.md)

Klient [DHL Express MyDHL API](https://developer.dhl.com/api-reference/dhl-express-mydhl-api) dla Laravela:

- typowany builder przesyłki: nadawca, odbiorca, paczki z wagą i wymiarami lub opakowaniem DHL, referencje, usługi
  dodatkowe (ubezpieczenie, cło opłacone, paperless trade, ...), płatnik i konto do cła, zamówienie kuriera,
  powiadomienie e-mail
- przesyłki celne z deklaracją eksportową i fakturą handlową generowaną przez DHL (z numerami VAT i EORI)
- etykiety PDF, ZPL, EPL lub LP2 i inne dokumenty zdekodowane z base64; walidacja bez tworzenia przesyłki
- wycena i lista produktów dla trasy, z ceną w walucie rozliczeniowej i szacowanym terminem doręczenia
- śledzenie z typowanymi punktami kontrolnymi i znormalizowanym statusem, do 200 przesyłek w jednym wywołaniu;
  elektroniczne potwierdzenie doręczenia; obrazy dokumentów celnych i listu przewozowego
- kurier (zamówienie i anulowanie), walidacja adresu, dane referencyjne
- wiele kont DHL Express (nazwane połączenia i `DhlExpress::using()`), zdarzenia Laravela, komenda `dhl-express:check`

[English documentation](README.md)

## DHL Express czy DHL Parcel?

DHL Express i DHL Parcel Polska to osobne spółki DHL z osobnymi umowami, numerami klienta i API. Ten pakiet obsługuje
**DHL Express** (międzynarodowa sieć kurierska z gwarantowanym terminem, MyDHL API na `express.api.dhl.com`, dane
dostępowe HTTP Basic wydawane przez DHL Express i numer konta DHL Express, kody produktów takie jak `P`, `D`, `U`,
`N`). Do krajowej sieci paczkowej (DHL24 WebAPI, DHL Parcel Polska) użyj
[beziworld/laravel-dhl-parcel](https://github.com/beziworld/laravel-dhl-parcel). Danych dostępowych, etykiet,
numerów przesyłek i zamówień kuriera obu usług nie można stosować zamiennie.

## Dlaczego ten pakiet

| Pakiet | API | Laravel 12/13 | Uwagi |
|---|---|---|---|
| `korbeil/dhl-express-php-api`, `sonnenglas/mydhl-php-sdk` | MyDHL REST | to nie są pakiety Laravela | SDK niezależne od frameworka |
| `dhl/sdk-api-express`, `dreipunktnull/dhl-express` | stare SOAP/XML | nie | ostatnie wydania 2018 do 2020 |
| `elitedevsolution/laravel-dhl-api`, `jackbayliss/laravel-dhl-api` | stare XML-PI | nie | nieutrzymywane |

Pakiet korzysta z MyDHL API 3.4.1 i dokłada typowany builder, zdekodowane dokumenty, oba formaty błędów MyDHL
zamienione na jeden wyjątek, wiele kont, klienta HTTP Laravela (`Http::fake()` działa w Twoich testach), zasadę „bez
automatycznego ponawiania zapisów" oraz zdarzenia Laravela.

## Instalacja

```bash
composer require beziworld/laravel-dhl-express
php artisan vendor:publish --tag=dhl-express-config   # opcjonalnie
```

```dotenv
DHL_EXPRESS_USERNAME=...            # klucz MyDHL API (z wdrożenia w DHL Express)
DHL_EXPRESS_PASSWORD=...            # secret MyDHL API
DHL_EXPRESS_ACCOUNT_NUMBER=123456789
DHL_EXPRESS_SANDBOX=true            # express.api.dhl.com/mydhlapi/test, 500 wywołań dziennie

DHL_EXPRESS_SHIPPER_NAME="Jan Nowak"
DHL_EXPRESS_SHIPPER_COMPANY="ACME Sp. z o.o."
DHL_EXPRESS_SHIPPER_PHONE=+48500600700
DHL_EXPRESS_SHIPPER_EMAIL=sklep@example.com
DHL_EXPRESS_SHIPPER_ADDRESS="ul. Prosta 1"
DHL_EXPRESS_SHIPPER_CITY=Warszawa
DHL_EXPRESS_SHIPPER_POSTAL_CODE=00-001
DHL_EXPRESS_SHIPPER_COUNTRY=PL
DHL_EXPRESS_SHIPPER_VAT=PL5250000000
DHL_EXPRESS_SHIPPER_EORI=PL525000000000000

DHL_EXPRESS_UNITS=metric            # metric (kg, cm) albo imperial (lb, in)
DHL_EXPRESS_LABEL_FORMAT=pdf        # pdf, zpl, epl lub lp2
DHL_EXPRESS_TIMEZONE=Europe/Warsaw  # planowane godziny nadania
```

Sprawdzenie danych dostępowych wywołaniem tylko do odczytu (walidacja adresu): `php artisan dhl-express:check`.

## Nadanie przesyłki

```php
use Beziworld\DhlExpress\Data\Money;
use Beziworld\DhlExpress\Data\Parcel;
use Beziworld\DhlExpress\Data\Party;
use Beziworld\DhlExpress\Enums\LabelFormat;
use Beziworld\DhlExpress\Facades\DhlExpress;

$shipment = DhlExpress::shipment()
    ->to(new Party('Max Mustermann', 'Potsdamer Str. 1', 'Berlin', '10785', 'DE', phone: '+49301234', email: 'max@example.com'))
    ->product('U')                                   // kody dostępne na trasie zwraca rates()
    ->parcel(new Parcel(weight: 1.5, length: 20, width: 15, height: 10, reference: 'ORDER-1'))
    ->description('Books')
    ->reference('ORDER-1')
    ->labelFormat(LabelFormat::Zpl)
    ->insurance(Money::of(200, 'EUR'))
    ->create();

$shipment->trackingNumber;            // numer listu przewozowego, np. 1234567890
$shipment->packageTrackingNumbers;    // numery paczek JD...
$shipment->label()->content;          // zdekodowana etykieta
$shipment->trackingUrl;
```

Zapisz dokumenty od razu po utworzeniu przesyłki: MyDHL nie ma endpointu do ponownego pobrania etykiety ani do
anulowania przesyłki (nieużyta przesyłka po prostu nie zostaje nadana).

Pozostałe opcje buildera: `shipper()`, `plannedAt()` (domyślnie za 15 minut, MyDHL odrzuca czas z przeszłości),
`incoterm()`, `service($code, ?Money)`, `payer()`, `dutiesAndTaxesAccount()`, `requestPickup($closeTime, $location)`,
`withWaybill()`, `withRateEstimates()`, `notify($email)` oraz `with([...])` dla dowolnego innego elementu głównego.
`validate()` sprawdza przesyłkę z `validateDataOnly=true` bez jej tworzenia; `toArray()` zwraca treść żądania.

### Przesyłki celne

```php
use Beziworld\DhlExpress\Data\Customs;
use Beziworld\DhlExpress\Data\CustomsItem;

$shipment = DhlExpress::shipment()
    ->to(new Party('John Smith', '5th Avenue 1', 'New York', '10001', 'US', phone: '+12125550100', provinceCode: 'NY'))
    ->product('P')
    ->parcel(new Parcel(1.0, 30, 20, 10))
    ->description('Cotton T-shirts')
    ->incoterm('DAP')
    ->customs(new Customs(
        items: [new CustomsItem('Cotton T-shirt', quantity: 3, unitPrice: '12.00', netWeight: 0.6, originCountry: 'PL', hsCode: '610910')],
        currency: 'USD',
        invoiceNumber: 'FV/1/2026',
        exportReasonType: 'commercial_purpose_or_sale',
    ))
    ->create();

$shipment->document('invoice')?->content;   // faktura handlowa wygenerowana przez DHL
```

## Wycena i produkty

```php
$rates = DhlExpress::shipment()->to($receiver)->parcel(new Parcel(1.5, 20, 15, 10))->rates();   // od najtańszej

$rates[0]->productCode;          // U
$rates[0]->productName;          // EXPRESS WORLDWIDE EU
$rates[0]->total;                // Money w walucie rozliczeniowej (BILLC)
$rates[0]->estimatedDelivery;    // CarbonImmutable
$rates[0]->transitDays;

DhlExpress::products($shipper, $receiver, new Parcel(1.5, 20, 15, 10));   // produkty bez cen
```

## Śledzenie

```php
$shipment = DhlExpress::track('9356579890');

$shipment->status;           // TrackingStatus::Delivered, OutForDelivery, PickedUp, InTransit, Exception, Returned, Unknown
$shipment->deliveredAt();
$shipment->signedBy;
foreach ($shipment->events as $event) {   // od najnowszego
    $event->occurredAt;      // czas lokalny z przesunięciem GMT podanym przez DHL
    $event->typeCode;        // kod punktu kontrolnego, np. PU, WC, OK
    $event->description;
    $event->location;        // obszar obsługi, np. Berlin-DE
}

DhlExpress::trackMany(['9356579890', '4818240420']);
DhlExpress::proofOfDelivery('9356579890')->content;        // PDF
DhlExpress::shipmentImages('9356579890', now(), 'commercial-invoice');
DhlExpress::referenceData('trackingEventCode');            // pełna lista kodów punktów kontrolnych
```

Środowisko testowe śledzi tylko numery udostępnione przez DHL (na przykład `9356579890`); przesyłek utworzonych w
środowisku testowym nie da się śledzić.

## Kurier i adresy

```php
use Beziworld\DhlExpress\Data\PickupRequest;

$pickup = DhlExpress::schedulePickup(new PickupRequest(
    readyAt: now('Europe/Warsaw')->addDay()->setTime(14, 0),
    closeTime: '18:00',
    parcels: [new Parcel(1.5, 20, 15, 10)],
    productCode: 'U',
    location: 'recepcja',
));
DhlExpress::cancelPickup($pickup->number(), requestorName: 'Jan Nowak', reason: 'not needed');

DhlExpress::validateAddress('PL', '00-001', 'Warszawa', 'pickup');   // list<AddressMatch> z obszarami obsługi
```

## Wiele kont

```php
DhlExpress::connection('de')->shipment()->...;   // połączenia z config/dhl-express.php
DhlExpress::using(['username' => $tenant->dhl_key, 'password' => $tenant->dhl_secret, 'account_number' => $tenant->dhl_account])->track('9356579890');
```

## Zdarzenia

`ShipmentCreated`, `PickupScheduled` i `PickupCancelled` (przestrzeń nazw `Beziworld\DhlExpress\Events`).

## Błędy

| Wyjątek | Kiedy |
|---|---|
| `ApiException` | MyDHL odrzucił żądanie albo był nieosiągalny: `errorCode()` (numeryczny kod DHL z pola detail, np. `998`), `detail()`, `details()`, `httpStatus()`, `isValidationError()` (400/422), `isAuthenticationError()`, `isNotFound()`, `isRateLimited()` |
| `InvalidConfiguration` | brak danych dostępowych, numeru konta, nadawcy, odbiorcy, produktu, opisu zawartości lub paczek |

Oba dziedziczą po `DhlExpressException`. Wywołania tylko do odczytu są ponawiane po błędach połączenia, HTTP 5xx i HTTP 429 bez Retry-After
(`DHL_EXPRESS_RETRY_ATTEMPTS`); przesyłki i zamówienia kuriera nigdy nie są ponawiane automatycznie.

## Śledzenie statusów

MyDHL API nie oferuje webhooków statusów, dlatego `php artisan dhl-express:track` odpytuje API śledzenia MyDHL i wysyła zdarzenie
`Beziworld\DhlExpress\Events\ShipmentStatusChanged`, gdy status przesyłki różni się od ostatnio widzianego (pierwsze odczytanie też jest
zmianą). Zdarzenie zawiera `trackingNumber`, ostatnie zdarzenie `event` (`TrackingEvent`), `status`
i `previousStatus` (kody punktów kontrolnych, np. `PU`, `WC` lub `OK`; `null` przy pierwszym odczycie), całą przesyłkę `shipment` i nazwę połączenia `connection`.

Numery są śledzone partiami do 200 w jednym zapytaniu. `--connection=nazwa` wybiera inne konto.

```bash
php artisan dhl-express:track 9356579890 4818240420
```

Bez argumentów komenda śledzi numery zwrócone przez resolver: klasę wywoływalną (`__invoke`) pobieraną
z kontenera, która zwraca iterowalną listę numerów.

```php
// config/dhl-express.php: 'tracking' => ['resolver' => App\Shipping\UndeliveredDhlExpressShipments::class, ...]
final class UndeliveredDhlExpressShipments
{
    public function __invoke(): iterable
    {
        return Order::query()
            ->whereNotNull('dhl_tracking_number')
            ->whereNull('delivered_at')
            ->where('shipped_at', '>=', now()->subDays(30))
            ->lazy()
            ->pluck('dhl_tracking_number');
    }
}

// routes/console.php
Schedule::command('dhl-express:track')->everyThirtyMinutes();
```

Ostatni status każdego numeru jest trzymany w `DHL_EXPRESS_TRACKING_CACHE_STORE` (domyślny store, gdy puste) przez
`DHL_EXPRESS_TRACKING_TTL` sekund (30 dni). Błąd jednego numeru jest raportowany i nie zatrzymuje pozostałych; komenda
kończy się wtedy kodem błędu. Status jest zapamiętywany dopiero po wysłaniu zdarzenia, więc listener, który rzucił
wyjątek, dostanie zdarzenie ponownie przy następnym uruchomieniu.

## Testy w aplikacji

`DhlExpress::fake()` podmienia odpowiedzi DHL Express na przygotowane dla środowiska testowego i produkcyjnego, więc w testach działa
prawdziwy klient, obiekty danych i buildery, bez połączenia z siecią. Asercje widzą tylko zapytania wysłane do
DHL Express.

```php
use Beziworld\DhlExpress\Facades\DhlExpress;

DhlExpress::fake();
DhlExpress::fake(['/shipments/*/tracking*' => ['shipments' => [...]]]);   // nadpisanie dowolnego endpointu

DhlExpress::assertShipmentCreated(fn (array $body) => $body['productCode'] === 'P');
DhlExpress::assertTracked('1234567890');
DhlExpress::assertPickupScheduled();
DhlExpress::assertSentCount(3);
DhlExpress::assertNothingSent();
```

## Niezawodność i diagnostyka

- **Ponawianie:** odczyty (wyceny, produkty, śledzenie, potwierdzenie doręczenia, walidacja adresów, dane referencyjne) są ponawiane po błędach połączenia, HTTP 5xx i HTTP 429 bez Retry-After, z rosnącym opóźnieniem
  (`DHL_EXPRESS_RETRY_ATTEMPTS=3`, `DHL_EXPRESS_RETRY_SLEEP=200` ms, `1` wyłącza). Przesyłki i zamówienia kuriera są wysyłane
  dokładnie raz.
- **Logi:** `DHL_EXPRESS_LOG_CHANNEL` wskazuje kanał logów, do którego trafia metoda, URL, status i czas każdego
  zapytania. Treść, nagłówki i dane dostępowe nigdy nie są logowane.
- **Sprawdzenie połączenia:** `php artisan dhl-express:ping` (alias `dhl-express:check`) weryfikuje dane dostępowe wywołaniem tylko do
  odczytu (walidacja adresu) dla każdego połączenia.
- **About:** `php artisan about` pokazuje środowisko, obecność danych dostępowych, liczbę połączeń, resolver śledzenia i kanał logów.

## Rozwój

```bash
composer install
composer ci   # pint --test, phpstan (poziom 8), pest
```

## Autor

Pakiet tworzy i utrzymuje **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu).

- E-mail: [biuro@beziworld.eu](mailto:biuro@beziworld.eu)
- Zgłoszenia: [GitHub issues](https://github.com/beziworld/laravel-dhl-express/issues)

Potrzebujesz integracji? Skontaktuj się przez [beziworld.eu](https://beziworld.eu).

### Inne pakiety autora

[laravel-dhl-parcel](https://github.com/beziworld/laravel-dhl-parcel) ·
[laravel-ups](https://github.com/beziworld/laravel-ups) ·
[laravel-fedex](https://github.com/beziworld/laravel-fedex) ·
[laravel-dpd](https://github.com/beziworld/laravel-dpd) ·
[laravel-inpost](https://github.com/beziworld/laravel-inpost)

## Licencja

MIT. Zobacz [LICENSE.md](LICENSE.md). Pakiet nie jest powiązany z DHL ani Deutsche Post DHL Group ani przez nie
wspierany. DHL jest zastrzeżonym znakiem towarowym Deutsche Post AG.
