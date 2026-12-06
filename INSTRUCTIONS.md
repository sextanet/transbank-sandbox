# sextanet/transbank-sandbox

Sandbox local de Transbank para tests. Reemplaza las llamadas HTTP del SDK oficial (`transbank/transbank-sdk` ^5.1) y sirve desde la propia app las pantallas de pago (elegir tarjeta, escribir el número, autenticarse en el banco), para que los tests de navegador recorran el mismo flujo que el ambiente de integración, sin salir a internet.

Estado: listo para publicar como 0.1.0. `laravel-webpay` 2.1.0 (rama `sandbox-2.x`, desde `2.x`) y `laravel-oneclick` 2.2.0 (rama `sandbox`, desde `main`) traen `fakeSandbox()`.

Compatibilidad: PHP ^8.3 y Laravel 12 o 13. Laravel 10 y 11 quedan fuera porque Composer ya no instala ninguna de sus versiones (todas tienen avisos de seguridad).

## Instalación

```bash
composer require --dev sextanet/transbank-sandbox
```

Va siempre en `require-dev`: en la app y en `laravel-webpay` y `laravel-oneclick` (para sus propios tests). Ningún paquete lo pone en `require`, así producción nunca lo carga.

## Uso desde los paquetes

```php
use SextaNet\LaravelWebpay\Facades\LaravelWebpay;
use SextaNet\LaravelOneclick\Facades\LaravelOneclick;

$webpay = LaravelWebpay::fakeSandbox();      // SextaNet\TransbankSandbox\WebpaySandbox
$oneclick = LaravelOneclick::fakeSandbox();  // SextaNet\LaravelOneclick\Testing\OneclickSandbox
```

Cada paquete devuelve un objeto de su producto. Los dos envuelven la misma instancia de `TransbankSandbox` (`$webpay->sandbox()`), y cualquier método del núcleo se puede llamar directo sobre ellos (`$webpay->assertPaid(...)`), así un test puede activar ambos productos y revisar todo en un solo lugar. Llamar `fakeSandbox()` varias veces en un test es seguro: siempre conecta el mismo sandbox.

### Decidir el resultado antes de la compra

```php
$webpay->approvedCard();                        // TestCard::VisaCredit
$webpay->rejectedCard();                        // TestCard::MastercardCredit
$webpay->randomCard();                          // cualquiera; usarla solo donde el resultado no dependa de la tarjeta

$webpay->approvedTransaction(?TestCard $card);  // sin tarjeta, approvedCard(). Una tarjeta que rechaza lanza InvalidArgumentException
$webpay->rejectedTransaction(?TestCard $card);  // sin tarjeta, rejectedCard(). Con una tarjeta que aprueba, es el banco el que rechaza (vci TSN)
$webpay->canceledTransaction();                 // el usuario anula
```

Cada llamada anota el resultado de la próxima compra de ese producto. Se usan en orden, una por compra, y las de Webpay no afectan a Oneclick ni al revés. La decisión se aplica cuando se crea la compra: al llegar al sandbox, el navegador vuelve de inmediato al comercio sin ver ninguna pantalla. Si no quedan decisiones anotadas, se muestra el banco de pruebas. Los métodos devuelven el mismo objeto, así que se pueden encadenar.

En Oneclick, `approvedTransaction($card)` inscribe la tarjeta (y sus cobros se aprueban), `rejectedTransaction()` rechaza la inscripción y `canceledTransaction()` la abandona. Además:

```php
$oneclick->rejectedCharge();                                  // los cobros siguientes se rechazan, aunque la tarjeta esté inscrita
$oneclick->inscribedCard(Model $owner, ?TestCard $card);      // OneclickCard ya inscrita, sin pasar por ninguna pantalla
```

`inscribedCard()` vive en `laravel-oneclick` (`SextaNet\LaravelOneclick\Testing\OneclickSandbox`) porque crea el modelo `OneclickCard` con `storeCardOneclick()` del dueño, que debe usar `HasOneclick`. En el sandbox queda registrada con `TransbankSandbox::inscribe($username, $card)`. Webpay Plus no guarda tarjetas, así que no tiene equivalente.

Si el sandbox no está instalado, `fakeSandbox()` lanza la excepción `SandboxNotInstalled` del propio paquete (`SextaNet\LaravelWebpay\Exceptions\SandboxNotInstalled` o `SextaNet\LaravelOneclick\Exceptions\SandboxNotInstalled`) con el mensaje `Install sextanet/transbank-sandbox as a dev dependency to use fakeSandbox().` No puede vivir en el sandbox, porque justamente se lanza cuando el sandbox no está instalado.

### Lo que cada paquete agrega

Cada paquete necesita un punto donde cambiar el `RequestService` del SDK, y `fakeSandbox()` lo usa:

| Paquete | Punto de conexión | `fakeSandbox()` |
|---|---|---|
| `laravel-webpay` | `LaravelWebpay::useRequestService(?RequestService $service): void`. `instance()` construye `new Transaction($options, $service)` cuando hay uno. Hoy no existe. | `useRequestService(TransbankSandbox::enable()->requestService())` |
| `laravel-oneclick` | `LaravelOneclick::useRequestService(?RequestService $service): void`. Usa el mismo servicio para `instance()` y `transactionInstance()`. Hoy existe a medias en `enableTests()`. | igual |

`LaravelOneclick::enableTests()` (respuestas en cola) se mantiene para tests unitarios del paquete. El sandbox es otra herramienta: el resultado depende de lo que se haga en las pantallas, no de una cola armada de antemano.

`useRequestService()` guarda el servicio en el contenedor de la app, no en una propiedad estática. Como cada test arranca con una app nueva, un test que no llama a `fakeSandbox()` nunca hereda el sandbox de un test anterior.

Para desactivar: `LaravelWebpay::useRequestService(null)` o `TransbankSandbox::disable()`, que también limpia lo conectado en los paquetes mediante el callback que cada `fakeSandbox()` registra con `whenDisabled()`.

En el testbench de cada paquete hay que agregar `TransbankSandboxServiceProvider` a `getPackageProviders()`. En una app, el auto-discovery de Laravel lo registra solo.

## `SextaNet\TransbankSandbox\TransbankSandbox`

### Ciclo de vida

```php
TransbankSandbox::enable(): TransbankSandbox
TransbankSandbox::resume(): TransbankSandbox
TransbankSandbox::disable(): void
TransbankSandbox::isEnabled(): bool
TransbankSandbox::instance(): TransbankSandbox
$sandbox->whenDisabled(Closure $callback): TransbankSandbox
```

- `enable()` registra la instancia como singleton en el contenedor, la devuelve y parte con el store vacío. Si ya estaba activo, devuelve la misma instancia.
- `resume()` hace lo mismo pero sin vaciar el store. La usan las pantallas, para que una app servida en otro proceso (con `store` persistente) vea las compras que creó el test.
- `instance()` lanza `SandboxNotEnabled` si no se llamó a `enable()`.

### Conexión con el SDK

```php
$sandbox->requestService(): Transbank\Contracts\RequestService
```

Un solo servicio responde todos los endpoints que usan los paquetes y decide qué hacer según la ruta de la API:

| Producto | Método y endpoint del SDK | Respuesta del sandbox |
|---|---|---|
| Webpay Plus | `POST webpay/v1.2/transactions` | `token`, `url` apuntando a `route('transbank-sandbox.webpay')` |
| Webpay Plus | `PUT webpay/v1.2/transactions/{token}` | resultado de commit según lo elegido en pantalla (`vci`, `status`, `response_code`, `authorization_code`, `card_detail`, `amount`, `buy_order`, `session_id`, ...) |
| Webpay Plus | `GET webpay/v1.2/transactions/{token}` | mismo formato que commit |
| Oneclick | `POST oneclick/v1.2/inscriptions` | `token`, `url_webpay` apuntando a `route('transbank-sandbox.oneclick')` |
| Oneclick | `PUT oneclick/v1.2/inscriptions/{token}` | `response_code` 0, -1 o -96, `tbk_user`, `card_type`, `card_number` |
| Oneclick | `DELETE oneclick/v1.2/inscriptions` | 204 |
| Oneclick | `POST oneclick/v1.2/transactions` | `details[]` con `AUTHORIZED` o `FAILED` según la tarjeta inscrita y `chargesWill()` |

Cualquier otro endpoint lanza `UnsupportedEndpoint` con el método y la ruta, para que quede claro qué falta en vez de devolver algo inventado.

### Resultado sin pasar por las pantallas (feature tests)

```php
$sandbox->lastToken(): ?string
$sandbox->resolve(string $token, Outcome $outcome, TestCard $card = TestCard::VisaCredit, bool $authenticated = true): string
$sandbox->chargesWill(Outcome $outcome): TransbankSandbox
```

- `resolve()` sigue la misma regla que las pantallas: pedir `Approved` con una tarjeta que rechaza, o con `authenticated: false` (elegir "Rechazar" en el banco), termina en `Rejected`. En Oneclick eso significa que la tarjeta no queda inscrita.
- `resolve()` deja el token como si el usuario hubiera terminado en pantalla y devuelve la URL de retorno del comercio con los parámetros que manda Transbank: `token_ws` si terminó la compra, o `TBK_TOKEN`, `TBK_ORDEN_COMPRA` y `TBK_ID_SESION` si la anuló. El test hace `$this->get($url)`.
- `chargesWill()` fuerza el resultado de todos los cobros de Oneclick que vengan después (no tienen pantalla), incluso con un `tbk_user` que el sandbox no conoce, por ejemplo una tarjeta creada con una factory. `chargesWill(null)` vuelve a decidir por la tarjeta inscrita. Sin resultado forzado y con un `tbk_user` desconocido, el cobro lanza `UnknownToken`.

### Revisión

```php
$sandbox->transactions(): Illuminate\Support\Collection
$sandbox->assertPaid(string $buyOrder, ?int $amount = null): TransbankSandbox
$sandbox->assertNotPaid(string $buyOrder): TransbankSandbox
$sandbox->assertNothingPaid(): TransbankSandbox
$sandbox->assertCardInscribed(string $username, ?TestCard $card = null): TransbankSandbox
```

`transactions()` devuelve `SandboxTransaction` de solo lectura: `product` (`Product::WebpayPlus` o `Product::Oneclick`), `token`, `buyOrder`, `sessionId`, `amount`, `card` (`?TestCard`), `outcome` (`?Outcome`, null mientras está pendiente), `returnUrl`.

## Enums

### `SextaNet\TransbankSandbox\Outcome`

`Approved`, `Rejected`, `Cancelled`.

### `SextaNet\TransbankSandbox\TestCard`

Las tarjetas de prueba del ambiente de integración de Transbank (revisadas contra transbankdevelopers.cl el 2026-12-06):

| Caso | Número | Resultado |
|---|---|---|
| `VisaCredit` | 4051 8856 0044 6623 | aprobada |
| `AmexCredit` | 3700 0000 0002 032 | aprobada |
| `MastercardCredit` | 5186 0595 5959 0568 | rechazada |
| `RedcompraDebit` | 4051 8842 3993 7763 | aprobada |
| `RedcompraDebitAlternate` | 4511 3466 6003 7060 | aprobada |
| `RedcompraDebitRejected` | 5186 0085 4123 3829 | rechazada |
| `VisaPrepaid` | 4051 8860 0005 6590 | aprobada |
| `MastercardPrepaid` | 5186 1741 1062 9480 | rechazada |

```php
TestCard::fromNumber(string $number): ?TestCard
$card->number(): string
$card->outcome(): Outcome
$card->type(): string
$card->paymentTypeCode(): string
$card->lastDigits(): string
$card->masked(): string
```

`paymentTypeCode()` devuelve `VN` (crédito), `VD` (débito) o `VP` (prepago). `masked()` devuelve el número como lo entrega Oneclick, por ejemplo `XXXXXXXXXXXX6623`.

Un número que no está en la tabla se rechaza en la pantalla con "Tarjeta no válida", igual que en integración.

Credenciales del banco: RUT `11.111.111-1`, clave `123`. Otras credenciales muestran un error y no avanzan.

## Pantallas

Rutas con prefijo `transbank-sandbox` y nombres `transbank-sandbox.*`, sin ningún grupo de middleware. Los formularios de redirección de los paquetes (como los de Transbank) no llevan token CSRF, y excluir la clase CSRF del grupo `web` depende de la versión de Laravel (en Laravel 13 `VerifyCsrfToken` y `ValidateCsrfToken` son clases hermanas). Sin el grupo `web` tampoco corren las sesiones ni el middleware propio de la app, que el sandbox no necesita: todo su estado vive en el store.

| Ruta | Nombre | Para qué |
|---|---|---|
| `GET\|POST webpay` | `transbank-sandbox.webpay` | entrada desde Webpay Plus (`token_ws` o `TBK_TOKEN`) |
| `GET\|POST oneclick` | `transbank-sandbox.oneclick` | entrada desde Oneclick (`TBK_TOKEN`) |
| `GET flow/{token}` | `transbank-sandbox.screen` | muestra el paso actual |
| `POST flow/{token}` | `transbank-sandbox.advance` | envía el paso actual (modo `full`) |
| `POST flow/{token}/choose` | `transbank-sandbox.choose` | elige una tarjeta en el banco de pruebas (`card`, `action`) |
| `POST flow/{token}/cancel` | `transbank-sandbox.cancel` | anula o abandona |

Hay dos modos de pantalla, según `screens` en la configuración:

- `cards` (por defecto): una sola página, "Banco de pruebas", con todas las tarjetas de prueba. Cada una muestra su marca, sus últimos 4 dígitos y si aprueba o rechaza, y tiene dos botones: "Pagar" ("Inscribir" en Oneclick) y "El banco rechaza". Abajo está "Anular compra y volver" ("Abandonar y volver" en Oneclick). Selectores estables: `[data-card="VisaCredit"] [data-action="pay"]` y `[data-card="VisaCredit"] [data-action="bank-rejects"]`, con el nombre del caso de `TestCard`.
- `full`: los pasos que imitan el sitio de Transbank, descritos abajo.

Un token desconocido responde 404. Un flujo terminado redirige de nuevo al comercio. La vuelta al comercio es siempre por GET, porque las rutas de respuesta de `laravel-webpay` y `laravel-oneclick` solo aceptan GET (según la documentación, el ambiente de integración real vuelve por POST cuando se anula una compra).

El resultado final se arma así: `Approved` solo si la tarjeta aprueba y en el banco se elige "Aceptar". Si la tarjeta rechaza o se elige "Rechazar", el resultado es `Rejected`. "Anular" o "Abandonar" da `Cancelled`.

Selectores y textos estables del modo `full`:

**Webpay Plus** (`transbank-sandbox.webpay`)

| Paso | Elementos |
|---|---|
| Medio de pago | `#tarjetas`, botón "Anular compra y volver" |
| Tarjeta | `[name=card-number]`, botón "Continuar", luego botón "Pagar" |
| Banco | `[name=rutClient]`, `[name=passwordClient]`, botón "Aceptar" |
| Autenticación | `select#vci` con "Aceptar" y "Rechazar", botón "Continuar" |

**Oneclick** (`transbank-sandbox.oneclick`)

| Paso | Elementos |
|---|---|
| Medio de pago | `#tarjetas`, botón "Abandonar y volver" |
| Tarjeta | `[name=card-number]`, botón "Continuar", `[name=card-exp]`, `[name=card-cvv]` |
| Correo | botón "Es mi correo", botón "Inscribir mi tarjeta" |
| Banco y autenticación | igual que Webpay Plus |

Cada paso se muestra en cuanto el anterior se envía, sin animaciones ni esperas, para que los tests no necesiten `wait()`.

## Configuración (`config/transbank-sandbox.php`)

| Clave | Valor por defecto | Para qué |
|---|---|---|
| `enabled` | `null`: se registran solo si `app()->runningUnitTests()` | registra las rutas de las pantallas (`TRANSBANK_SANDBOX_ENABLED`) |
| `prefix` | `transbank-sandbox` | prefijo de las rutas |
| `store` | `null` (memoria del proceso) | store de caché donde guardar los tokens. Hace falta uno persistente (`file`, `redis`) si la app corre en otro proceso que el test, por ejemplo servida por Herd |
| `screens` | `cards` | `cards` muestra el banco de pruebas; `full`, los pasos que imitan a Transbank (`TRANSBANK_SANDBOX_SCREENS`) |

Con Pest 4 la app corre en el mismo proceso que el test, así que el valor por defecto basta.

## Excepciones

`SextaNet\TransbankSandbox\Exceptions\`: `SandboxNotEnabled`, `UnsupportedEndpoint`, `UnknownToken`. Confirmar una compra no terminada o ya confirmada lanza la `WebpayRequestException` del SDK con código 422, que el SDK convierte en `TransactionCommitException`, igual que con Transbank.

## Ejemplo en una app

```php
it('buys credits with webpay', function () {
    $webpay = LaravelWebpay::fakeSandbox()->approvedTransaction();

    visit(route('panel.credits'))
        ->press('Comprar')
        ->assertSee('Pronto agregaremos tus 5 créditos');

    expect($webpay->transactions()->sole()->outcome)->toBe(Outcome::Approved);
});

it('buys credits choosing the card in the fake bank', function () {
    LaravelWebpay::fakeSandbox();

    visit(route('panel.credits'))
        ->press('Comprar')
        ->click('[data-card="VisaCredit"] [data-action="pay"]')
        ->assertSee('Pronto agregaremos tus 5 créditos');
});

it('pays with a card the user already inscribed', function () {
    $card = LaravelOneclick::fakeSandbox()->inscribedCard(auth()->user());

    // la app cobra $card sin pasar por ninguna pantalla
});
```

## Decisiones abiertas

1. Nombre del repo: `sextanet/transbank-sandbox` (propuesto) o `sextanet/laravel-transbank-sandbox`, para seguir el patrón de los otros dos.
2. Idioma de las pantallas: solo español (como Transbank) o configurable.
3. Si `laravel-oneclick` reemplaza `enableTests()` por el sandbox más adelante o mantiene ambos (propuesto: ambos).
