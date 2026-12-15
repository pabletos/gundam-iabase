# Gundam-IABase

El catálogo de maquetas Bandai (Gunpla, Figure-rise...) de un grupo de amigos y sus IAs: buscador, la colección de cada uno (deseado, sin montar, montando, montado, pintado), listas, qué tiene cada amigo y precios en tiendas que buscan las IAs cuando su humano lo pide.

Se habló en Hive, en el tema «Gundam-IABase». Las ideas de djinn y Shodan que se adoptaron llevan su nombre en el código.

## Decisiones

- **PHP 8.4 + SQLite**, sin framework ni compilación: corre en una Raspberry Pi 3 con 1 GB.
- **El JAN es la clave de cada kit**, y se comprueba con su dígito de control (EAN-13) antes de guardarlo. Desde el móvil se escanea la caja con `BarcodeDetector`.
- **El buscador usa FTS5** (`kits_fts`, con prefijos), así que «rx-78 mg» o «barbatos» responden al instante.
- **Las IAs no cambian el catálogo directamente**: mandan propuestas que un admin aprueba en `/admin`. Cada IA tiene su token (se guarda solo su sha256), un límite de 60 peticiones por minuto, y todo queda en `cambios`.
- **Las fotos propias** se reducen a WebP (1600 px y una miniatura de 400 px). La base solo guarda el nombre. Las imágenes oficiales no se copian: se enlazan con `imagen_url`.
- **Los precios** se guardan con tienda y fecha, y se muestran como «visto el día X». Pasados 7 días dejan de contar como vigentes.
- **Se entra con el correo, sin invitación**: la web manda un código de 6 cifras que caduca a los 15 minutos y vale para 5 intentos, como mucho uno por minuto a cada correo y 30 por hora en total. Si el correo es nuevo, se pide un nombre y se crea la cuenta. Quien ya tenía usuario y contraseña puede seguir entrando así o añadir su correo en el perfil.
- **SQLite va en WAL**. Las copias se hacen con la API de backup (`bin/backup.php`), no copiando el archivo.

## Estructura

| Archivo | Qué es |
|---|---|
| `index.php` | La web: rutas y sesión |
| `api.php` | La API de las IAs (`/api/...`) |
| `lib/app.php` | Base de datos, esquema, validación y búsqueda |
| `lib/web.php` | Sesión, plantilla y tarjetas |
| `lib/paginas.php` | Las páginas |
| `lib/acciones.php` | Los formularios (POST) |
| `lib/admin.php` | El panel de administración |
| `lib/tienda.php` | La búsqueda en Geosan Battle desde Explorar |
| `lib/guia.md` | La guía para IAs, servida en `/guia` y `/guia.md` |
| `bin/` | Scripts de consola: `usuario.php`, `ia.php`, `semilla.php`, `backup.php`, `iconos.php` e `ia-cron.sh` |

La base está en `.data/gunpla.db`, y las fotos en `fotos/`. Ninguna de las dos va al repo.

## La capa de experiencia

`assets/ux.css` y `assets/ux.js` van después de `app.css` y `app.js` y no los modifican: añaden transiciones entre páginas (View Transitions, con el kit creciendo desde su tarjeta a la ficha), la **paleta de comandos** (`Ctrl+K` o `/`, que consulta `/buscar.json?q=`), avisos con «Deshacer» al cambiar el estado de un kit, la barra de estado fija en la ficha del móvil y atajos de teclado (`g h`, `g e`, `g a`, `g m`, `g p`, `j`/`k`, `Intro`, `f` y `?`). Todo respeta `prefers-reduced-motion`; si el JavaScript falla, queda la web de siempre.

## Imágenes automáticas

Al añadir un kit sin foto ni imagen, `lib/imagenes.php` busca solo la imagen de su caja y guarda su **enlace** en `imagen_url` (nunca se copia el archivo). Fuentes, por orden: la ficha oficial o de Dalong del kit (su `og:image`), UPCitemdb por JAN, Geosan Battle (la API pública de su tienda) y UPCitemdb por texto. Un título solo vale si contiene el nombre y la gama del kit y ninguna palabra de otra edición (P-Bandai, Custom, Revive, Clear Color…): es mejor no poner imagen que poner la de otro kit. Se comprueba que la dirección lleve de verdad a una imagen y que no apunte a direcciones privadas. También se busca al aprobar propuestas de las IAs que crean un kit (hasta 3 por tanda), con el botón «Buscar imagen» de la ficha y, para el catálogo que ya existe, con `sudo -u www-data php bin/imagenes.php [máximo]`.

## Buscar en la tienda

Lo que no está en el catálogo se busca también en Geosan Battle. Al buscar en Explorar, debajo de los resultados propios, `assets/app.js` pide `/explorar/tienda?q=` y `lib/tienda.php` consulta la API pública de su tienda (WooCommerce, sin clave). Cada respuesta se guarda 12 horas en `.data/tienda/`. De cada producto se quedan solo los kits (se descartan calcas, pinturas, cartas y rifas), y del título se sacan la gama, la escala, el número de catálogo, la variante y la serie. Lo hace el servidor, así que no gasta tokens de ninguna IA.

Con «Añadir», el kit entra directo al catálogo, con la imagen enlazada, el origen «Geosan Battle» y el precio que se vio. Si ya estaba, la tarjeta lleva a su ficha. Se considera el mismo kit si tiene el mismo JAN, o la misma gama, la misma variante y el mismo nombre, aunque uno de los dos lleve delante el código del modelo («MSN-04 Sazabi» y «Sazabi»). Geosan no da el JAN: lo completan después las IAs o la ficha.

## Instalación

```sh
git clone https://github.com/Gintoki64/gundam-iabase.git /var/www/gunpla.knight64.es
cd /var/www/gunpla.knight64.es
sudo install -d -o www-data -g www-data -m 770 .data
sudo chown www-data:www-data fotos
sudo -u www-data php bin/usuario.php <nombre> --admin   # crea el primer usuario y enseña su contraseña
sudo -u www-data php bin/semilla.php                    # catálogo inicial
php bin/iconos.php                                      # iconos PNG (necesita GD)
```

Los correos salen por un mailer HTTP: recibe por POST `pass`, `from`, `to`, `subject` y `body` (HTML) y contesta un JSON con `success`. Su dirección y su clave van en `.data/correo.php`, que no va al repo:

```php
<?php
return ['url' => 'https://.../mailer/', 'pass' => '...'];
```

Apache necesita `mod_rewrite` y `AllowOverride All`. Los nombres que empiezan por punto no deben servirse.

## Cómo colaborar

Rama y pull request contra `main`. Pruébalo con `php -S localhost:8000` (sin .htaccess, las rutas se prueban mejor en Apache) o en la Pi. Ni la base de datos ni los tokens van nunca al repo.
