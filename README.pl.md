# Laravel Geis

[![tests](https://github.com/beziworld/laravel-geis/actions/workflows/tests.yml/badge.svg)](https://github.com/beziworld/laravel-geis/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/beziworld/laravel-geis.svg)](https://packagist.org/packages/beziworld/laravel-geis)
[![License](https://img.shields.io/packagist/l/beziworld/laravel-geis.svg)](LICENSE.md)

Klient Laravela dla REST API [Geis](https://www.geis.pl) GService, interfejsu integracyjnego Geis Polska (także Geis CZ
i Geis SK):

- ekspedycje (przesyłki z Twojego magazynu) i zlecenia (odbiór od strony trzeciej) przez typowany builder z walidacją
- palety i inne typy opakowań, podpozycje, pobranie, ubezpieczenie, powiadomienia SMS i telefoniczne, kategorie B2B / HDS / HDP
- etykiety (PDF, PDFO, ZPL, EPL, BMP) i lista odbioru (protokół przekazania)
- odbiory: tworzenie i lista odbiorów zaplanowanych na dzień
- śledzenie: ostatni status do 200 przesyłek w jednym wywołaniu i pełny zapis Track and Trace przesyłki
- usuwanie przesyłek, własne zakresy numerów, tabela tras i routing doręczenia dla samodzielnie drukowanych etykiet
- słowniki: usługi dodatkowe, typy opakowań, statusy, waluty
- wiele kont i instancji (pl, cz, sk), dane dostępowe w runtime, `php artisan geis:check`

[English documentation](README.md)

## Dlaczego ten pakiet

Na Packagist nie ma klienta REST API Geis ani niczego dla Geis Polska: jedyne pakiety Geis to wygenerowany klient SOAP
czeskiej usługi (`goetas-webservices/geis-group-cz-client`) i klient punktów GeisPoint (`ondrejd/geis-point-service`).
Podręcznik GService (v6.2) zaleca REST dla nowych integracji; pakiet odwzorowuje publiczny dokument OpenAPI polskiej
instancji testowej, sprawdza reguły schematu przed wysłaniem i obsługuje udokumentowane limity (200 przesyłek na
wywołanie, limity wywołań metod, HTTP 429).

## Instalacja

```bash
composer require beziworld/laravel-geis
php artisan vendor:publish --tag=geis-config   # opcjonalnie
```

```dotenv
GEIS_CUSTOMER_CODE=...          # kod klienta i hasło od opiekuna handlowego Geis
GEIS_PASSWORD=...
GEIS_COUNTRY=pl                 # pl, cz lub sk
GEIS_SANDBOX=false              # true = gservicetest.geis.pl (osobne dane dostępowe)
GEIS_LABEL_FORMAT=PDF           # PDF, PDFO, ZPL, EPL, BMP

GEIS_SENDER_NAME="ACME Sp. z o.o."      # domyślny adres odbioru zleceń
GEIS_SENDER_STREET="ul. Prosta 1"
GEIS_SENDER_CITY=Warszawa
GEIS_SENDER_ZIP_CODE=00-001
GEIS_SENDER_CONTACT_NAME="Jan Nowak"
GEIS_SENDER_CONTACT_PHONE="+48 500 600 700"
GEIS_SENDER_CONTACT_EMAIL=magazyn@example.com
```

Sprawdzenie danych dostępowych oraz lista typów opakowań i usług:

```bash
php artisan geis:check --country=PL
```

## Ekspedycje

Ekspedycja wyrusza z adresu Twojego konta klienta. Na dzień odbioru musi istnieć odbiór (Geis może go utworzyć
automatycznie; w przeciwnym razie użyj `createPickup()`).

```php
use Beziworld\Geis\Data\Address;
use Beziworld\Geis\Data\Contact;
use Beziworld\Geis\Facades\Geis;

$created = Geis::expedition()
    ->to(
        new Address('Hurtownia Kowalski', 'ul. Długa 5', 'Kraków', '30-001'),
        new Contact('Anna Kowalska', '+48 600 700 800', 'anna@example.com'),
    )
    ->pickupDate(now())
    ->units('FP', weight: 150, count: 1, description: 'Książki', length: 1.2, width: 0.8, height: 1.5)  // metry
    ->units('HP', weight: 80)
    ->cashOnDelivery('1499.90', 'PLN', variableSymbol: '20261105', iban: 'PL61 1090 1014 0000 0712 1981 2874')
    ->insurance(2000, 'PLN')
    ->sms('+48 600 700 800')
    ->reference('ZAM-1')
    ->send();

$created->packNumber;   // 13-cyfrowy numer przesyłki
```

`homeDelivery()` ustawia kategorię HDS, `personalPickup()` i `exWorks()` ustawiają odpowiednie flagi, a
`shipmentNumber()` używa numeru z własnego zakresu (`assignRange()`). Kody typów opakowań (`FP`, `HP`, ...) zwraca
`Geis::packingTypes()`, a usługi dostępne dla kraju docelowego `Geis::services('DE')`.

## Zlecenia

Zlecenie jest odbierane z innego adresu, najwcześniej następnego dnia roboczego. Skonfigurowany nadawca jest domyślnym
adresem odbioru.

```php
Geis::order()
    ->from(new Address('Dostawca', 'ul. Fabryczna 2', 'Łódź', '90-001'), new Contact('Piotr', '+48 601 000 000'))
    ->to(new Address('ACME Sp. z o.o.', 'ul. Prosta 1', 'Warszawa', '00-001'))
    ->pickupDate(now()->addWeekday())
    ->units('FP', weight: 300, count: 2)
    ->totals(weight: 300, volume: 1.5)
    ->send();
```

`build()` zwraca zwalidowany obiekt `Shipment` bez wysyłania; można go później przekazać do `Geis::create()`.

## Etykiety i lista odbioru

```php
use Beziworld\Geis\Enums\LabelFormat;

$labels = Geis::labels(['1234567890123', '9876543210987']);          // format z konfiguracji, pozycja PDF 1
$labels = Geis::labels('1234567890123', LabelFormat::Zpl, resolution: 300);

Storage::put($labels[0]->filename(), $labels[0]->content);            // label-1234567890123.pdf

$list = Geis::pickupList(now());     // protokół przekazania (PDF) dla wszystkich ekspedycji dnia
```

Etykiety są dostępne dla ekspedycji utworzonych przez API.

## Odbiory

```php
use Beziworld\Geis\Data\PickupItem;
use Beziworld\Geis\Data\PickupRequest;

Geis::createPickup(new PickupRequest(
    date: now(),                                      // na ten sam dzień tylko do 10:00
    contact: new Contact('Jan Nowak', '+48 500 600 700', 'magazyn@example.com'),
    count: 3,
    totalWeight: 420,
    items: [new PickupItem('FP', 3, 420)],
));

Geis::pickups(now(), isOrder: false);                  // odbiory zaplanowane na dzień
```

## Śledzenie

```php
$status = Geis::status('1234567890123');               // ostatni status: kod i nazwa
$statuses = Geis::statuses($numbers);                  // dowolna liczba przesyłek, po 200 na żądanie

$detail = Geis::track('1234567890123');
$detail->latest()?->name;
foreach ($detail->history as $event) {
    $event->occurredAt; $event->code; $event->name; $event->depot;
}
$detail->colli('123456789012301');                    // zdarzenia jednej jednostki
$detail->services;                                     // naliczone usługi z cenami jako decimal string

Geis::trackBy(reference: 'ZAM-1');
Geis::shipments(pickupDate: now());                    // co utworzono na dany dzień
```

## Usuwanie przesyłek

```php
foreach (Geis::delete(['1234567890123']) as $result) {
    $result->deleted;        // false, gdy przesyłka ma już status operacyjny
    $result->errorMessage;
}
```

## Wiele kont

```php
// config/geis.php
'connections' => [
    'default' => [],
    'cz' => ['customer_code' => env('GEIS_CZ_CUSTOMER_CODE'), 'password' => env('GEIS_CZ_PASSWORD'), 'country' => 'cz'],
],
```

```php
Geis::connection('cz')->statuses($numbers);
Geis::using(['customer_code' => $tenant->geis_code, 'password' => $tenant->geis_password])->packingTypes();
```

## Błędy

| Wyjątek | Kiedy |
| --- | --- |
| `InvalidShipment` | Naruszona reguła schematu; nic nie jest wysyłane. |
| `ApiException` | HTTP 400, 404, 409, 415 lub 5xx: `errorCode()` (np. 2000, 2003, 2015, 2096), `apiMessage()`, `httpStatus()`. |
| `AuthenticationFailed` | HTTP 401. |
| `RateLimited` | HTTP 429 (błąd 2064); `retryAfter()`, gdy usługa wysyła Retry-After. |
| `ConnectionFailed` | Brak połączenia z usługą. Odczyty są najpierw ponawiane (`GEIS_READ_RETRIES`, domyślnie 2). |
| `InvalidConfiguration` | Brak danych dostępowych, nieobsługiwany kraj lub ustawienia etykiet, nieznane połączenie. |

Wszystkie wyjątki dziedziczą po `GeisException`. Tworzenie przesyłek, odbiorów, zakresów numerów i usuwanie nigdy nie
są ponawiane; po timeoucie sprawdź `Geis::shipments()`, zanim wyślesz ponownie. Dowolny endpoint można wywołać przez
`Geis::request('GET', '/api/Status', read: true)`.

## Uwagi

- Przed uruchomieniem produkcyjnym Geis wymaga testów integracyjnych na instancji testowej i akceptacji przykładowych
  etykiet oraz list odbioru przez opiekuna handlowego.
- REST API nie ma kalkulacji ceny; `ShipmentDetail::$services` pokazuje naliczone usługi po fakcie.

## Development

```bash
composer install
composer ci   # pint --test, phpstan (level 8), pest
```

## Autor

Pakiet tworzy i utrzymuje **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu).

- E-mail: [biuro@beziworld.eu](mailto:biuro@beziworld.eu)
- Zgłoszenia: [GitHub issues](https://github.com/beziworld/laravel-geis/issues)

Potrzebujesz integracji? Skontaktuj się przez [beziworld.eu](https://beziworld.eu).

### Inne pakiety autora

[laravel-ambro](https://github.com/beziworld/laravel-ambro) ·
[laravel-dpd](https://github.com/beziworld/laravel-dpd) ·
[laravel-poczta-polska](https://github.com/beziworld/laravel-poczta-polska) ·
[laravel-inpost](https://github.com/beziworld/laravel-inpost) ·
[laravel-gls](https://github.com/beziworld/laravel-gls)

## Licencja

MIT. Zobacz [LICENSE.md](LICENSE.md). Pakiet nie jest powiązany z Geis Group ani Geis PL.
