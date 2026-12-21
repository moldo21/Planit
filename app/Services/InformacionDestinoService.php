<?php

namespace App\Services;

use App\Models\Ciudad;
use App\Support\CountryName;

class InformacionDestinoService
{
    public function construirInfoAeropuerto(Ciudad $destino): array
    {
        $iata = strtoupper((string) $destino->codigo_iata);

        $nombre = $this->limpiarNombreCiudad($destino->nombre);
        $base = [
            'titulo' => __('Aeropuerto de :city (:iata)', ['city' => $nombre, 'iata' => $iata]),
            'resumen' => __('Información orientativa para planificar tu salida y llegada en el aeropuerto de :city.', ['city' => $nombre]),
            'terminal' => __('Consulta la terminal asignada en tu tarjeta de embarque y en los paneles del aeropuerto, ya que puede variar según operativa diaria.'),
            'facturacion' => [
                __('Cierre estimado de facturación (vuelos nacionales/Schengen): 40 minutos antes de la salida.'),
                __('Cierre estimado de facturación (vuelos no Schengen): 60 minutos antes de la salida.'),
                __('Cierre estimado de puerta de embarque: 20 minutos antes de la salida.'),
            ],
            'transporte' => [
                __('Taxi y VTC en paradas oficiales de llegadas.'),
                __('Bus aeropuerto con frecuencias reforzadas en hora punta.'),
                __('Tren/metro según conectividad de la ciudad.'),
                __('Alquiler de coche en terminal o edificio anexo.'),
            ],
            'servicios' => [
                __('Control de seguridad con carriles estándar y prioridad según tarifa/disponibilidad.'),
                __('Restauración, tiendas duty free y zonas de descanso en terminal.'),
                __('Asistencia PMR bajo solicitud previa con la aerolínea.'),
                __('Mostradores de información y objetos perdidos gestionados por el aeropuerto.'),
            ],
            'nota' => __('Los horarios y terminales son orientativos y pueden cambiar por motivos operativos.'),
        ];

        $porIata = [
            'BCN' => [
                'titulo' => __('Aeropuerto de Barcelona-El Prat (BCN)'),
                'resumen' => __('El aeropuerto Josep Tarradellas Barcelona-El Prat es el principal punto de conexión aérea de Cataluña y opera vuelos nacionales, europeos e internacionales.'),
                'terminal' => __('La operativa se concentra en T1 y T2. En rutas regulares de corto y medio radio, muchas salidas se canalizan por la T1, pero conviene confirmar siempre en tu reserva.'),
                'transporte' => [
                    __('Aerobús entre el aeropuerto y Plaça Catalunya con salidas frecuentes.'),
                    __('Línea de metro L9 Sud con conexión a la red urbana.'),
                    __('Tren Rodalies R2 Nord (desde T2) hacia Barcelona y área metropolitana.'),
                    __('Taxi y VTC autorizados en salidas de terminal.'),
                ],
            ],
            'MAD' => [
                'titulo' => __('Aeropuerto Adolfo Suárez Madrid-Barajas (MAD)'),
                'resumen' => __('Madrid-Barajas es uno de los principales hubs del sur de Europa, con alta conectividad nacional e internacional.'),
                'terminal' => __('El aeropuerto opera con T1, T2, T3 y T4/T4s. Revisa siempre la terminal en el localizador para evitar desplazamientos internos de última hora.'),
                'transporte' => [
                    __('Metro Línea 8 hasta Nuevos Ministerios.'),
                    __('Cercanías C1/C10 con acceso a la T4.'),
                    __('Bus Exprés Aeropuerto 24 horas al centro de Madrid.'),
                    __('Taxi/VTC y alquiler de coche en todas las terminales principales.'),
                ],
            ],
            'CDG' => [
                'titulo' => __('Aeropuerto Paris-Charles de Gaulle (CDG)'),
                'resumen' => __('Paris-Charles de Gaulle es el mayor aeropuerto de Francia y uno de los más transitados de Europa.'),
                'terminal' => __('CDG dispone de varias terminales y satélites. Los tiempos de traslado interno pueden ser elevados, por lo que se recomienda llegar con antelación.'),
                'transporte' => [
                    __('RER B hacia el centro de París.'),
                    __('Buses directos a puntos clave de la ciudad.'),
                    __('Taxi oficial con tarifa regulada por zonas.'),
                    __('VTC y alquiler de coche en terminales habilitadas.'),
                ],
            ],
            'ORY' => [
                'titulo' => __('Aeropuerto de Paris-Orly (ORY)'),
                'resumen' => __('Paris-Orly concentra gran parte del tráfico doméstico francés y rutas europeas de corto y medio radio.'),
                'terminal' => __('El aeropuerto se divide en zonas Orly 1-2-3-4. Consulta tu puerta y zona con antelación para optimizar el acceso al control.'),
            ],
            'LHR' => [
                'titulo' => __('Aeropuerto de Londres-Heathrow (LHR)'),
                'resumen' => __('Heathrow es uno de los mayores aeropuertos internacionales del mundo, con alto volumen de conexiones intercontinentales.'),
                'terminal' => __('Opera con múltiples terminales (T2, T3, T4 y T5). El tránsito entre terminales puede requerir bus o tren interno.'),
            ],
            'LIS' => [
                'titulo' => __('Aeropuerto Humberto Delgado de Lisboa (LIS)'),
                'resumen' => __('Lisboa ofrece conexiones frecuentes con la península ibérica y capitales europeas.'),
                'terminal' => __('El aeropuerto opera principalmente con Terminal 1 y Terminal 2; revisa en tu reserva la asignación de compañía y puerta.'),
            ],
            'FCO' => [
                'titulo' => __('Aeropuerto de Roma-Fiumicino (FCO)'),
                'resumen' => __('Roma-Fiumicino es la principal puerta internacional de Italia, con gran actividad durante todo el año.'),
                'terminal' => __('La distribución por terminales varía según destino y aerolínea. Se recomienda revisar paneles y app del aeropuerto al llegar.'),
            ],
            'AMS' => [
                'titulo' => __('Aeropuerto de Amsterdam-Schiphol (AMS)'),
                'resumen' => __('Schiphol destaca por su terminal integrada y una red de rutas europeas e intercontinentales muy extensa.'),
                'terminal' => __('Aunque la terminal es unificada, las puertas se distribuyen en distintos muelles; calcula tiempo adicional para caminar hasta embarque.'),
            ],
        ];

        return array_merge($base, $porIata[$iata] ?? []);
    }

    public function construirInfoTuristica(Ciudad $destino): array
    {
        $nombre = $this->limpiarNombreCiudad($destino->nombre);
        $pais = CountryName::label($destino->pais);
        $iata = strtoupper((string) $destino->codigo_iata);

        $base = [
            'intro' => __(':city combina puntos culturales, zonas de ocio y propuestas gastronómicas que permiten planificar escapadas de fin de semana o viajes más largos.', ['city' => $nombre]),
            'imprescindibles' => [
                __('Centro histórico y principales plazas de la ciudad.'),
                __('Museos o espacios culturales representativos.'),
                __('Miradores, paseos urbanos o zonas naturales cercanas.'),
            ],
            'barrios' => [
                __('Área céntrica para visitas culturales y compras.'),
                __('Zona moderna con restaurantes, ocio y vida nocturna.'),
                __('Barrios residenciales con ambiente local y menor afluencia turística.'),
            ],
            'gastronomia' => [
                __('Prueba la cocina local en mercados y restaurantes tradicionales.'),
                __('Reserva en zonas de alta demanda durante fines de semana y festivos.'),
            ],
            'movilidad' => [
                __('Prioriza transporte público para desplazarte en horas punta.'),
                __('Valora bonos de 24/48/72h para reducir costes de movilidad.'),
            ],
            'mejor_epoca' => __('Primavera y otoño suelen ofrecer un equilibrio favorable entre clima y afluencia de visitantes.'),
            'nota' => __('Revisa siempre las fuentes oficiales de turismo local para horarios, eventos y posibles restricciones.'),
        ];

        $porIata = [
            'BCN' => [
                'intro' => __('Barcelona ofrece una mezcla única de arquitectura modernista, playa urbana y barrios con identidad propia.'),
                'imprescindibles' => [
                    __('Sagrada Familia y entorno modernista de Gaudí.'),
                    __('Barrio Gótico, Catedral y plazas históricas.'),
                    __('Passeig de Gràcia, Casa Batlló y La Pedrera.'),
                    __('Montjuïc y su red de museos y miradores.'),
                ],
                'barrios' => [
                    __('Eixample para arquitectura y compras.'),
                    __('El Born para cultura, tapas y vida nocturna.'),
                    __('Barceloneta y frente marítimo para playa y ocio.'),
                ],
                'gastronomia' => [
                    __('Cocina catalana, arroces y tapeo en mercados como la Boqueria.'),
                    __('Evita horas punta en zonas turísticas para una mejor experiencia.'),
                ],
            ],
            'MAD' => [
                'intro' => __('Madrid destaca por su oferta cultural, parques urbanos y una escena gastronómica muy variada durante todo el año.'),
                'imprescindibles' => [
                    __('Triángulo del Arte: Prado, Reina Sofía y Thyssen.'),
                    __('Parque del Retiro y entorno de Alcalá.'),
                    __('Palacio Real, Plaza Mayor y Madrid de los Austrias.'),
                ],
                'barrios' => [
                    __('Sol y Gran Vía para primera visita.'),
                    __('Malasaña y Chueca para ambiente urbano y restauración.'),
                    __('La Latina para tapeo y domingo en El Rastro.'),
                ],
            ],
            'CDG' => [
                'intro' => __('París combina patrimonio histórico, museos de referencia mundial y barrios con una fuerte identidad cultural.'),
                'imprescindibles' => [
                    __('Torre Eiffel y orillas del Sena.'),
                    __('Museo del Louvre y zona de Tuileries.'),
                    __('Montmartre y Basílica del Sacré-Coeur.'),
                ],
            ],
            'ORY' => [
                'intro' => __('París permite diseñar rutas culturales, gastronómicas y de compras en pocos días gracias a su excelente red de transporte.'),
            ],
            'LHR' => [
                'intro' => __('Londres reúne museos gratuitos, mercados históricos y barrios multiculturales ideales para viajes cortos y largos.'),
            ],
            'FCO' => [
                'intro' => __('Roma ofrece historia monumental, arte y gastronomía italiana en un trazado urbano perfecto para recorrer a pie.'),
            ],
        ];

        $info = array_merge($base, $porIata[$iata] ?? []);
        $info['resumen_local'] = __(':city (:iata), en :country, es una opción muy completa para escapadas urbanas y viajes culturales.', ['city' => $nombre, 'iata' => $iata, 'country' => $pais]);

        return $info;
    }

    public function limpiarNombreCiudad(string $nombre): string
    {
        return \App\Support\CityName::label($nombre);
    }
}
