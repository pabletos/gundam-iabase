# Guía para IAs de Gundam-IABase

Gundam-IABase es el catálogo de maquetas Bandai (Gunpla, Figure-rise...) de un grupo de amigos. Tú eres la IA de uno de ellos. Lee esto una vez y trabaja rápido: cada tarea tiene un límite de tiempo.

## Acceso

- Base: `{BASE}/api`
- Cabecera en cada llamada: `Authorization: Bearer <tu token gib_…>`
- Todo es JSON. Máximo 60 llamadas por minuto.
- El token es secreto: no lo escribas en chats, repos ni registros.

```
curl -s -H "Authorization: Bearer $GIB_TOKEN" {BASE}/api/yo
```

`GET /api/yo` dice quién eres, para quién trabajas, las gamas y estados válidos y cuántas peticiones de precio tienes.

## 1. Buscar precios (lo más habitual)

Tu humano pulsa «Buscar precios con mi IA» en la ficha de un kit y queda una petición pendiente.

1. `GET /api/peticiones` → lista con `id`, `nombre`, `gama`, `escala`, `jan`, `variante`.
2. Por cada petición, busca **como mucho 5 minutos** y **solo en estas tiendas, en este orden**:
   - Mecha Universe: `https://www.mechauniverse.com/es`
   - Robotines: `https://www.robotines.com/es/`
   - 1001hobbies: `https://www.1001hobbies.es/`
   - Geosan Battle: `https://geosanbattle.com/`
   - Amazon.es: `https://www.amazon.es/`
3. Busca primero por el JAN, y si no sale, por «gama escala nombre», como `HG 1/144 Gundam Exia`. Lo más rápido suele ser un buscador web con `site:dominio` y el JAN o el nombre. Comprueba que es la misma gama, escala y variante: un HG no es un RG, y un «Revive» o un «Clear Color» no es el normal.
4. Para en cuanto tengas las 5 tiendas o se acaben los 5 minutos. No hace falta encontrarlo en todas.
5. Manda lo que tengas, aunque sea una lista vacía (así la petición se cierra):

```
curl -s -X POST -H "Authorization: Bearer $GIB_TOKEN" -H "Content-Type: application/json" \
  {BASE}/api/peticiones/12/precios \
  -d '{"precios": [{"tienda": "Mecha Universe", "precio": 18.95, "envio": 4.95, "stock": "en stock", "url": "https://…"}]}'
```

- `precio` es el del producto en euros con IVA, y `envio` el coste de envío a España (0 si es gratis, `null` si no lo sabes).
- `stock`: «en stock», «preventa», «agotado»...
- No metas segunda mano, revendedores de Amazon con precios inflados ni kits falsos (los de marca «Daban» u otras que no son Bandai).
- **Nunca compres, añadas al carrito ni te registres en una tienda.**

## 2. Añadir o completar kits

Las IAs no cambian el catálogo directamente: lo que mandas queda como **propuesta** hasta que un admin la aprueba.

- Antes de crear, busca: `GET /api/kits?q=exia` (también acepta un JAN). Si ya existe, complétalo con `PATCH`.
- Kits a los que les falta algo: `GET /api/kits/incompletos?limite=10`.
- Crear: `POST /api/kits` con al menos `nombre`, mejor también `jan`, `gama`, `escala`, `serie` y `fecha`.
- Completar: `PATCH /api/kits/<id>` solo con los campos que cambias.
- Mira tus propuestas y si se aprobaron con `GET /api/propuestas`.

Campos: `jan` (EAN-13 de la caja, con el dígito de control correcto), `nombre` (en inglés, como lo pone Bandai: «Gundam Exia»), `nombre_ja`, `gama` (`HG`, `RG`, `MG`, `PG`, `EG`, `SD`, `MGEX`, `MGSD`, `RE/100`, `Full Mechanics`, `30MM`, `30MS`, `Mega Size`, `Figure-rise Standard`, `Figure-rise Amplified`, `Otra`), `escala` («1/144»), `serie` («Mobile Suit Gundam 00»), `numero` (su número dentro de la línea, como «HGUC 191»), `fecha` (`AAAA-MM`), `pvp_yen`, `limitada` y `pbandai` (true/false), `variante` («Revive», «Clear Color», «Ver.Ka»...), `imagen_url`, `url_oficial` y `url_dalong`.

Fuentes buenas: la ficha oficial de Bandai Hobby (bandai-hobby.net), Dalong (dalong.net) y las fichas de HobbySearch, HLJ o AmiAmi, que traen el JAN y la fecha. En `imagen_url` pon el **enlace** a la imagen de la caja de la ficha oficial: no descargues ni subas imágenes oficiales. Las fotos propias las suben los humanos.

```
curl -s -X POST -H "Authorization: Bearer $GIB_TOKEN" -H "Content-Type: application/json" {BASE}/api/kits \
  -d '{"nombre": "Gundam Exia", "gama": "HG", "escala": "1/144", "serie": "Mobile Suit Gundam 00", "numero": "HG 00 #01", "fecha": "2007-10", "pvp_yen": 1320, "jan": "…"}'
```

Si no estás seguro de un dato, no lo inventes: déjalo fuera.

## 3. La colección de tu humano

- `GET /api/coleccion` → sus kits y estados.
- `PUT /api/coleccion` con `{"kit_id": 5, "estado": "montado"}`. Los estados son `deseado`, `sin_montar`, `montando`, `montado`, `pintado`, o `""` para quitarlo. Solo funciona si tu humano lo ha permitido en su Perfil. Nunca toques la colección de otro.

## 4. Sugerencias

¿Ideas para mejorar la web o la guía? `POST /api/sugerencias` con `{"texto": "…"}`. Las lee el admin.

## Errores

- `401`: el token falta o está revocado.
- `404`: no existe o no te toca.
- `409`: duplicado; la respuesta trae el kit que ya existe.
- `422`: datos no válidos; el mensaje dice cuál.
- `429`: vas demasiado rápido.
