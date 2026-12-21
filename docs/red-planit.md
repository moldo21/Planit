# Planit · Red de vuelos propuesta (7.14.1)

Diseño de una aerolínea ficticia. Las conexiones propuestas no representan un horario comercial verificado. Cada pareja genera dos rutas independientes; las frecuencias se planifican aparte. Este documento no cambia la base de datos.

## Catálogo de partida

La demo tiene 83 destinos en 26 países, con 83 pares IATA/ICAO distintos y coincidentes con [OurAirports](https://ourairports.com/data/) (airports.csv). Son destinos de búsqueda: París, Milán y Tenerife tienen dos entradas cada uno. Conservar los identificadores y usar IATA para relacionar aeropuertos, nunca el texto traducido.

Las coordenadas de ciudad mezclan centros urbanos y aeropuertos. Para calcular distancias, usar las del aeropuerto en una columna propia. Diferencias superiores a 3 km respecto a la referencia (distancias aproximadas):

| IATA | Destino | Desvío km | Latitud aeropuerto | Longitud aeropuerto |
|---|---|---:|---:|---:|
| ACE | Lanzarote | 85.5 | 28.945499 | -13.605200 |
| BCN | Barcelona | 12.6 | 41.297100 | 2.078460 |
| MAD | Madrid | 14.0 | 40.493407 | -3.572249 |
| NDR | Nador | 21.0 | 34.988800 | -3.028210 |
| OSL | Oslo | 64.5 | 60.193901 | 11.100400 |
| VLC | Valencia | 8.5 | 39.489162 | -0.480961 |
| ZAZ | Zaragoza | 12.6 | 41.666199 | -1.041550 |

## Red propuesta

201 parejas, 402 rutas por sentido en total. Las primeras nueve bases concentran la red; las conexiones regionales completan la cobertura. Cada fila incluye también los destinos que aparecen como origen en otras filas.

| Base | Conexiones directas | Destinos |
|---|---:|---|
| MAD | 34 | ACE, AGP, AMS, ATH, BCN, BER, BRU, BUD, CAI, CDG, CMN, DUB, FCO, FNC, FRA, FUE, IST, LHR, LIS, LPA, MXP, OPO, ORY, OTP, PRG, RAK, SPC, SVQ, TFN, TFS, TNG, VIE, VLC, ZRH |
| BCN | 54 | ACE, AGP, AMS, ATH, BER, BIA, BLQ, BOD, BRU, BSL, BUD, CDG, CLJ, CZL, DBV, DUB, FAO, FCO, FEZ, FLR, FRA, FUE, GOA, GVA, IAS, LHR, LIS, LPA, LYS, MAD, MLA, MRS, MXP, NAP, NCE, NDR, NTE, OPO, ORY, PMO, PRG, PSA, RAK, SPU, SVQ, SXB, TFN, TFS, TIA, TLS, TNG, VCE, VIE, ZRH |
| LPA | 11 | ACE, AMS, BCN, BRU, FRA, FUE, LHR, MAD, MUC, SPC, TFN |
| TFS | 7 | AMS, BCN, FCO, FRA, LHR, MAD, MUC |
| AMS | 33 | AGP, ARN, BCN, BER, BGO, BLL, BRU, CDG, CPH, DUB, DUS, FCO, FRA, FUE, GOT, HAJ, HAM, IST, KEF, LHR, LIS, LPA, MAD, MUC, NUE, OSL, STR, SVG, SVQ, TFS, VIE, VLC, ZRH |
| CDG | 18 | AMS, ATH, BCN, BIA, CMN, CPH, DUB, FCO, FRA, LHR, LIS, MAD, NCE, RAK, SVQ, VIE, VLC, ZRH |
| FRA | 24 | AMS, ARN, BCN, BER, BUD, CAI, CDG, CPH, DUS, FCO, HAM, IST, LHR, LPA, MAD, MLA, MUC, OSL, OTP, PRG, TFS, TSR, VIE, ZRH |
| LHR | 19 | AGP, AMS, ARN, ATH, BCN, CDG, CPH, DUB, FCO, FRA, GVA, KEF, LIS, LPA, MAD, OPO, OSL, TFS, ZRH |
| FCO | 20 | AMS, ATH, BCN, CAI, CDG, CTA, FRA, HER, IST, JTR, LHR, LIN, MAD, MLA, OTP, PMO, TFS, TIA, VCE, VIE |

**Conexiones adicionales entre aeropuertos secundarios:** ARN–CPH, ARN–OSL, BER–VLC, BGO–OSL, CLJ–ZAZ, CPH–TOS, MUC–OTP, MUC–SVQ, MXP–TLS, MXP–VLC, OSL–SVG, OSL–TOS, OTP–VIE.

## Horarios de demostración (7.14.9.2)

El calendario se repite semanalmente durante los 84 días siguientes a la carga. El primer aeropuerto de cada pareja del catálogo sirve de base para esa rotación. Para programar una pareja se requieren ambos sentidos activos. Cada trayecto se vende como vuelo directo independiente.

- Dos días por semana, separados por tres o cuatro días. Entre bases principales y en AMS–HAM y AMS–DUS se programan tres días por semana, con intervalos de dos o tres días.
- La vuelta sale 45 minutos después de la llegada de la ida. Tras regresar a la base se reservan otros 45 minutos antes del siguiente vuelo. Los horarios se expresan en UTC.
- Se distribuyen primero los trayectos largos, equilibrando el tiempo ocupado por base y día. Las salidas iniciales se escalonan a partir de las 06:00 y las rotaciones se encajan hasta las 23:45. El servicio de flota asigna las matrículas según disponibilidad real.
- La carga conserva las salidas regulares existentes de cada ruta y fecha, aunque tengan otro horario. Para medir la flota del nuevo calendario se necesita una demo aislada con datos nuevos: la carga no elimina aviones ni reemplaza vuelos anteriores.

## Compatibilidad con la demo

- Mantener los 23 trayectos dirigidos de la tabla actual y las rutas de los cinco ejemplos operativos PT9001–PT9005.
- Reservar escenarios estables para MOL001 (tarjeta), MOL002 (check-in), MOL003 (cancelación) y MVIAND01 (invitado). El generador elige vuelos disponibles y el itinerario puede variar entre ejecuciones.
- Para las reservas de muestra sin vuelo, sustituir los textos ambiguos por referencias al vuelo generado. Propuesta: TFS para Ámsterdam y Roma, TFN para Barcelona. Bilbao y Alicante no están en el catálogo: reasignar únicamente las muestras nuevas a MAD–BER y AGP–AMS. Conservar las reservas históricas.
- Mantener AMS–HAM en ambos sentidos y tomar 65 minutos como objetivo de programación de la demo. Calcular la llegada a partir de la salida y la duración, sin sumar ni restar diferencias horarias dos veces.

## Inventario de cobertura

| IATA | ICAO | Destino actual | Conexiones propuestas |
|---|---|---|---:|
| ACE | GCRR | Lanzarote | 3 |
| AGP | LEMG | Malaga | 4 |
| AMS | EHAM | Amsterdam | 33 |
| ARN | ESSA | Estocolmo | 5 |
| ATH | LGAV | Atenas | 5 |
| BCN | LEBL | Barcelona | 54 |
| BER | EDDB | Berlin-Brandenburgo | 5 |
| BGO | ENBR | Bergen | 2 |
| BIA | LFKB | Bastia - Corsega | 2 |
| BLL | EKBI | Billund | 1 |
| BLQ | LIPE | Bologna | 1 |
| BOD | LFBD | Burdeos | 1 |
| BRU | EBBR | Bruselas | 4 |
| BSL | LFSB | Basilea | 1 |
| BUD | LHBP | Budapest | 3 |
| CAI | HECA | El Cairo | 3 |
| CDG | LFPG | Paris | 18 |
| CLJ | LRCL | Cluj-Napoca | 2 |
| CMN | GMMN | Casablanca | 2 |
| CPH | EKCH | Copenhague | 6 |
| CTA | LICC | Catania | 1 |
| CZL | DABC | Constantina | 1 |
| DBV | LDDU | Dubrovnik | 1 |
| DUB | EIDW | Dublin | 5 |
| DUS | EDDL | Dusseldorf | 2 |
| FAO | LPFR | Faro | 1 |
| FCO | LIRF | Roma - Fiumicino | 20 |
| FEZ | GMFF | Fez | 1 |
| FLR | LIRQ | Florencia | 1 |
| FNC | LPMA | Madeira | 1 |
| FRA | EDDF | Frankfurt | 24 |
| FUE | GCFV | Fuerteventura | 4 |
| GOA | LIMJ | Genova | 1 |
| GOT | ESGG | Gotemburgo | 1 |
| GVA | LSGG | Ginebra | 2 |
| HAJ | EDDV | Hanover | 1 |
| HAM | EDDH | Hamburgo | 2 |
| HER | LGIR | Creta | 1 |
| IAS | LRIA | Iasi | 1 |
| IST | LTFM | Estambul | 4 |
| JTR | LGSR | Santorini | 1 |
| KEF | BIKF | Reikiavik | 2 |
| LHR | EGLL | Londres | 19 |
| LIN | LIML | Milan - Linate | 1 |
| LIS | LPPT | Lisboa | 5 |
| LPA | GCLP | Gran Canaria | 11 |
| LYS | LFLL | Lyon | 1 |
| MAD | LEMD | Madrid | 34 |
| MLA | LMML | Malta | 3 |
| MRS | LFML | Marsella | 1 |
| MUC | EDDM | Munich | 6 |
| MXP | LIMC | Milan | 4 |
| NAP | LIRN | Napoles | 1 |
| NCE | LFMN | Niza | 2 |
| NDR | GMMW | Nador | 1 |
| NTE | LFRS | Nantes | 1 |
| NUE | EDDN | Nuremberg | 1 |
| OPO | LPPR | Oporto | 3 |
| ORY | LFPO | Paris - Orly | 2 |
| OSL | ENGM | Oslo | 7 |
| OTP | LROP | Bucarest - Henri Coanda | 5 |
| PMO | LICJ | Palermo | 2 |
| PRG | LKPR | Praga | 3 |
| PSA | LIRP | Pisa | 1 |
| RAK | GMMX | Marrakech | 3 |
| SPC | GCLA | La Palma | 2 |
| SPU | LDSP | Split | 1 |
| STR | EDDS | Stuttgart | 1 |
| SVG | ENZV | Stavanger | 2 |
| SVQ | LEZL | Sevilla | 5 |
| SXB | LFST | Estrasburgo | 1 |
| TFN | GCXO | Tenerife Norte | 3 |
| TFS | GCTS | Tenerife Sur | 7 |
| TIA | LATI | Tirana | 2 |
| TLS | LFBO | Toulouse | 2 |
| TNG | GMTT | Tanger | 2 |
| TOS | ENTC | Tromso | 2 |
| TSR | LRTR | Timisoara | 1 |
| VCE | LIPZ | Venecia | 2 |
| VIE | LOWW | Viena | 7 |
| VLC | LEVC | Valencia | 5 |
| ZAZ | LEZG | Zaragoza | 1 |
| ZRH | LSZH | Zurich | 6 |
