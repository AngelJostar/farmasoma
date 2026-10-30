<!doctype html>
<html lang="es">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Farmasoma | Pharmaceutical · Biotech · AI</title>
    <meta
      name="description"
      content="Landing page de Farmasoma: fabricación y distribución farmacéutica de vanguardia con biotecnología e inteligencia artificial."
    />
    <link rel="stylesheet" href="{{ asset('css/styles.css') }}" />
    <link rel="stylesheet" href="{{ asset('css/login.css') }}" />
  </head>
  <body data-login-open="{{ request()->boolean('login') || $errors->any() ? '1' : '0' }}">
    <header class="site-header" data-header>
      <a class="brand" href="#inicio" aria-label="Farmasoma inicio">
        <span class="brand-name">FARMASOMA</span>
        <span class="brand-tagline">PHARMACEUTICAL · BIOTECH · AI</span>
      </a>

      <button class="menu-toggle" type="button" aria-label="Abrir menú" aria-expanded="false" aria-controls="main-navigation" data-menu-toggle>
        <span></span>
        <span></span>
        <span></span>
      </button>

      <nav class="main-nav" id="main-navigation" aria-label="Navegación principal" data-nav>
        <a href="#inicio">Inicio</a>
        <a href="#nosotros">Nosotros</a>
        <a href="#tecnologia">Tecnología</a>
        <a href="#distribucion">Distribución</a>
        <a href="#productos">Productos</a>
        <a href="#contacto">Contacto</a>
      </nav>

      @auth
      <a class="profile-button" href="{{ route('marketing.dashboard') }}" aria-label="Abrir panel de marketing" title="Abrir panel de marketing">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
          <circle cx="12" cy="8" r="3.5"></circle>
          <path d="M5 21v-2a7 7 0 0 1 14 0v2"></path>
        </svg>
      </a>
      @else
      <button class="profile-button" type="button" aria-label="Iniciar sesión" title="Iniciar sesión" aria-haspopup="dialog" aria-controls="login-dialog" data-open-login>
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
          <circle cx="12" cy="8" r="3.5"></circle>
          <path d="M5 21v-2a7 7 0 0 1 14 0v2"></path>
        </svg>
      </button>
      @endauth
    </header>

    <main>
      <section class="hero section-snap" id="inicio">
        <div class="hero-bg" role="img" aria-label="Laboratorio farmaceutico de alta tecnologia"></div>
        <div class="hero-overlay"></div>

        <div class="hero-content reveal">
          <p class="eyebrow">Fabricación & Distribución Farmacéutica</p>
          <h1>
            Salud sin fronteras.
            <span>Farmacéutica de Vanguardia.</span>
          </h1>
          <p class="hero-copy">
            Integramos biotecnología e Inteligencia Artificial para garantizar medicamentos de calidad
            certificada en Estados Unidos, México y Centroamérica.
          </p>
          <div class="hero-actions">
            <a class="btn btn-primary" href="#productos">Conoce Nuestras Soluciones</a>
            <a class="btn btn-ghost" href="#contacto">Solicitar Cotización</a>
          </div>
        </div>

        <div class="metric-strip" aria-label="Indicadores principales de Farmasoma">
          <article>
            <strong>20+</strong>
            <span>Años de<br />experiencia</span>
          </article>
          <article>
            <strong>6</strong>
            <span>Centros de<br />distribución</span>
          </article>
          <article>
            <strong>1</strong>
            <span>Planta con líneas<br />de inyectables</span>
          </article>
          <article>
            <strong>AI+Bio</strong>
            <span>Integración<br />tecnológica</span>
          </article>
          <article>
            <strong>5</strong>
            <span>Países<br />atendidos</span>
          </article>
        </div>
      </section>

      <section class="section section-white" id="nosotros">
        <div class="section-heading reveal">
          <div>
            <p class="kicker">NOSOTROS - QUIÉNES SOMOS</p>
            <h2>Líderes en Salud Farmacéutica con Propósito y Tecnología.</h2>
          </div>
          <a class="section-link" href="https://www.farmasoma.com.mx" target="_blank" rel="noreferrer">
            farmasoma.com.mx
          </a>
        </div>

        <div class="about-layout">
          <div class="copy-column reveal">
            <p class="text-justify">
              Farmasoma es una empresa con más de dos décadas de trayectoria en la fabricación y distribución de
              medicamentos para el mercado internacional. Nacimos con la convicción de que el acceso a medicamentos
              de alta calidad no debe tener fronteras geográficas ni económicas.
            </p>
            <p class="text-justify">
              Hoy, combinamos la solidez de nuestra infraestructura logística con la potencia de la biotecnología
              moderna y sistemas de Inteligencia Artificial que supervisan cada etapa del ciclo de vida del
              medicamento: desde la síntesis molecular hasta la entrega al paciente final.
            </p>
          </div>

          <figure class="image-card reveal">
            <img src="{{ asset('assets/p03-nosotros.jpg') }}" alt="Especialista farmaceutica preparando una solucion en laboratorio" />
          </figure>
        </div>

        <div class="mission-grid reveal">
          <article>
            <h3>MISIÓN</h3>
            <p class="text-justify">
              Proveer medicamentos innovadores y accesibles que mejoren la calidad de vida, con estándares de
              manufactura que superen las regulaciones de la COFEPRIS, FDA y normativas centroamericanas.
            </p>
          </article>
          <article>
            <h3>VISIÓN</h3>
            <p class="text-justify">
              Ser la empresa farmacéutica de referencia en México y Centroamérica, reconocida por integrar
              biotecnología e IA en cada proceso, garantizando eficiencia, trazabilidad y excelencia en calidad.
            </p>
          </article>
          <article>
            <h3>VALORES</h3>
            <p class="text-justify">
              Integridad · Innovación · Compromiso con la salud · Responsabilidad social · Excelencia operativa ·
              Transparencia regulatoria · Colaboración estratégica.
            </p>
          </article>
        </div>

        <div class="feature-block reveal">
          <h3>¿Por qué elegir Farmasoma?</h3>
          <div class="feature-grid">
            <article>
              <span>B+</span>
              <h4>Biotecnología Integrada</h4>
              <p class="text-justify">Líneas de producción con bioreactores y tecnología de fermentación avanzada.</p>
            </article>
            <article>
              <span>AI</span>
              <h4>IA en Control de Calidad</h4>
              <p class="text-justify">Algoritmos que detectan desviaciones en tiempo real durante la manufactura.</p>
            </article>
            <article>
              <span>&gt;&gt;</span>
              <h4>Red Logística Estratégica</h4>
              <p class="text-justify">6 centros de distribución en México, El Salvador y Ecuador.</p>
            </article>
            <article>
              <span>OK</span>
              <h4>Cumplimiento Regulatorio</h4>
              <p class="text-justify">Certificaciones COFEPRIS, BPF y alineación con estándares internacionales.</p>
            </article>
          </div>
        </div>
      </section>

      <section class="section section-ice" id="tecnologia">
        <div class="section-heading reveal">
          <div>
            <p class="kicker">TECNOLOGÍA E INNOVACIÓN</p>
            <h2>Tecnología que cuida cada miligramo, cada entrega.</h2>
          </div>
        </div>

        <p class="lead reveal">
          En un mercado farmacéutico cada vez más exigente y regulado, la tecnología no es un lujo: es el estándar
          mínimo. Farmasoma invirtió en la integración de sistemas de Inteligencia Artificial y plataformas
          biotecnológicas que transforman la manera en que se fabrican, verifican y distribuyen los medicamentos.
        </p>

        <div class="tech-grid">
          <article class="tech-card reveal">
            <h3>Inteligencia Artificial Aplicada</h3>
            <ul>
              <li>Monitoreo en tiempo real de parámetros de manufactura: temperatura, pH, presión y humedad.</li>
              <li>Modelos predictivos que anticipan desviaciones de lote antes de que ocurran.</li>
              <li>Control automatizado de trazabilidad con visión computacional en líneas de inyectables.</li>
              <li>Análisis de cadena de frío durante distribución con alertas automáticas.</li>
              <li>Reportes regulatorios auto-generados para agilizar procesos de COFEPRIS.</li>
            </ul>
          </article>
          <article class="tech-card reveal">
            <h3>Integración Biotecnológica</h3>
            <ul>
              <li>Líneas de producción estéril de inyectables en planta Lerma, Estado de México.</li>
              <li>Bioreactores de última generación para principios activos biotecnológicos.</li>
              <li>Control microbiológico automatizado con técnicas PCR y espectroscopía.</li>
              <li>Formulación de genéricos de alta complejidad con bioequivalencia certificada.</li>
              <li>Cadena de custodia biologics con refrigeración activa y pasiva validada.</li>
            </ul>
          </article>
        </div>

        <div class="quality-flow reveal">
          <h3>Flujo de Calidad con IA: De Fábrica a Paciente</h3>
          <div class="flow-steps">
            <span>I+D<br />Formulación</span>
            <span>Síntesis<br />Fabricación</span>
            <span>Control<br />Calidad IA</span>
            <span>Almacén<br />Certificado</span>
            <span>Distribución<br />Trazable</span>
            <span>Entrega<br />Final</span>
          </div>
        </div>

        <div class="imperative reveal">
          <h3>Por Qué la IA Farmacéutica es Imperativa Ahora</h3>
          <div>
            <p class="text-justify">La COFEPRIS exige mayor trazabilidad y documentación electrónica de lotes desde 2023.</p>
            <p class="text-justify">El nearshoring farmacéutico posiciona a México como proveedor preferente para Norteamérica.</p>
            <p class="text-justify">La OMS estima que 10% de los medicamentos en países en desarrollo son falsificados: la IA es el antídoto.</p>
            <p class="text-justify">Las cadenas de suministro globales post-COVID exigen redundancia y visibilidad en tiempo real.</p>
          </div>
        </div>
      </section>

      <section class="section section-white distribution" id="distribucion">
        <div class="section-heading reveal">
          <div>
            <p class="kicker">RED DE DISTRIBUCIÓN</p>
            <h2>Presencia Estratégica. Cobertura Regional Total.</h2>
          </div>
        </div>

        <p class="lead reveal">
          Nuestra red logística ha sido diseñada para garantizar disponibilidad inmediata en los mercados más
          importantes de México y la región centroamericana. Cada almacén opera bajo protocolos BPF y cuenta con
          monitoreo continuo de temperatura y humedad integrado a nuestra plataforma de IA.
        </p>

        <div class="distribution-layout">
          <div class="coverage-map reveal">
            <h3>MAPA DE COBERTURA</h3>
            <div class="map-panel" aria-label="Mapa estilizado de cobertura regional">
              <img src="{{ asset('assets/mapa.png') }}" alt="Mapa estilizado de cobertura regional de Farmasoma en Mexico, Centroamerica y Sudamerica" />
            </div>
          </div>

          <div class="hub-list reveal">
            <article>
              <span>HUB CENTRAL</span>
              <h3>HOU Houston, Texas</h3>
              <p class="text-justify">Almacén central con capacidad 5,000 m². Distribución metropolitana express 24 hrs.</p>
            </article>
            <article>
              <span>HUB CENTRAL</span>
              <h3>CDMX Ciudad de México</h3>
              <p class="text-justify">Almacén central con capacidad 3,000 m². Distribución metropolitana express 24 hrs.</p>
            </article>
            <article>
              <span>PLANTA + ALMACÉN</span>
              <h3>TLK Toluca, Estado de México</h3>
              <p class="text-justify">Adyacente a planta Lerma. Centro de pre-distribución para zona centro-occidente.</p>
            </article>
            <article>
              <span>ALMACÉN NORTE</span>
              <h3>MTY Monterrey, México</h3>
              <p class="text-justify">Cobertura del norte industrial. Enlace con frontera para exportación.</p>
            </article>
            <article>
              <span>ALMACÉN SUR-SURESTE</span>
              <h3>MDA Mérida, México</h3>
              <p class="text-justify">Cobertura Yucatán, Campeche y Q. Roo. Puente logístico hacia Centroamérica.</p>
            </article>
            <article>
              <span>HUB CENTROAMÉRICA</span>
              <h3>SAL San Salvador, El Salvador</h3>
              <p class="text-justify">Distribución a Guatemala, Honduras, Nicaragua y Costa Rica.</p>
            </article>
            <article>
              <span>ALMACÉN SUDAMÉRICA</span>
              <h3>UIO Quito, Ecuador</h3>
              <p class="text-justify">Expansión estratégica hacia mercado andino. Certificado ISP / ARCSA.</p>
            </article>
          </div>
        </div>

        <div class="plant-card reveal">
          <img src="{{ asset('assets/p05-distribucion.jpg') }}" alt="Centro de distribucion farmaceutica Farmasoma con andenes de carga" />
          <div>
            <p class="kicker">Planta de Fabricación - Lerma, Estado de México</p>
            <h3>Líneas especializadas de inyectables · BPF · ISO · COFEPRIS / FDA</h3>
            <p class="text-justify">
              Líneas de llenado aséptico de ampolletas y viales. Capacidad: 50 millones de unidades/año ampliable.
              Salas blancas ISO 5/7/8 con flujo laminar certificado. Sistema de agua para inyección validado.
            </p>
          </div>
        </div>
      </section>

      <section class="value-section section-snap" id="valor">
        <div class="value-bg" role="img" aria-label="Fachada de planta farmaceutica Farmasoma"></div>
        <div class="value-overlay"></div>
        <div class="section value-content">
          <div class="section-heading reveal">
            <div>
              <p class="kicker">VALOR AGREGADO</p>
              <h2>Razones Concretas para Elegir a Farmasoma como su Socio Estratégico.</h2>
            </div>
          </div>

          <div class="reason-grid reveal">
            <article>
              <strong>01</strong>
              <p class="text-justify">
                México, con el T-MEC, es destino predilecto para relocalización farmacéutica. Farmasoma está lista
                para abastecer contratos de maquila y distribución a gran escala.
              </p>
            </article>
            <article>
              <strong>02</strong>
              <p class="text-justify">
                Nuestro sistema de IA genera dossieres técnicos automáticos, rastrea desviaciones y protege la
                continuidad regulatoria del negocio.
              </p>
            </article>
            <article>
              <strong>03</strong>
              <p class="text-justify">
                La red de 6 almacenes garantiza entrega en 24-48 horas en zona metropolitana y 48-72 horas en
                regiones, con GPS y temperatura en tiempo real.
              </p>
            </article>
            <article>
              <strong>04</strong>
              <p class="text-justify">
                Un solo socio que fabrica y distribuye reduce tiempos de ciclo, da visibilidad total del inventario y
                baja costos logísticos frente a proveedores separados.
              </p>
            </article>
            <article>
              <strong>05</strong>
              <p class="text-justify">
                Infraestructura activa en El Salvador y know-how regional para convertir productos en oferta regional
                en semanas, no en años.
              </p>
            </article>
            <article>
              <strong>06</strong>
              <p class="text-justify">
                Capacidad para escalar biológicos y biosimilares bajo contrato, sin inversión multimillonaria en
                infraestructura propia.
              </p>
            </article>
          </div>
        </div>
      </section>

      <section class="section section-white products" id="productos">
        <div class="section-heading reveal">
          <div>
            <p class="kicker">PRODUCTOS - PORTAFOLIO</p>
            <h2>Soluciones Farmacéuticas Completas para Cada Necesidad del Mercado.</h2>
          </div>
          <a class="btn btn-small" href="#contacto">Descargar Catálogo</a>
        </div>

        <div class="product-visual reveal">
          <img src="{{ asset('assets/p07-productos.jpg') }}" alt="Profesional farmaceutica observando empaque de medicamento" />
        </div>

        <div class="portfolio-grid reveal">
          <article>
            <p class="text-justify">MANUFACTURA PROPIA</p>
            <h3>Inyectables Estériles</h3>
            <span>Línea Flagship - Planta Lerma</span>
            <ul>
              <li>Ampolletas de solución inyectable</li>
              <li>Viales liofilizados y reconstituibles</li>
              <li>Bolsas IV poliméricas BFC</li>
              <li>Jeringas prellenadas certificadas</li>
            </ul>
          </article>
          <article>
            <p class="text-justify">GENÉRICOS BIOEQUIVALENTES</p>
            <h3>Sólidos Orales</h3>
            <span>Alta Rotación y Genéricos</span>
            <ul>
              <li>Tabletas simples y recubiertas</li>
              <li>Cápsulas de gelatina dura/blanda</li>
              <li>Polvos y granulados</li>
              <li>Tabletas de liberación prolongada</li>
            </ul>
          </article>
          <article>
            <p class="text-justify">BIOTECNOLOGÍA AVANZADA</p>
            <h3>Biológicos y Biotecnológicos</h3>
            <span>Segmento de Alto Crecimiento</span>
            <ul>
              <li>Biosimilares certificados</li>
              <li>Proteínas recombinantes</li>
              <li>Anticuerpos monoclonales (mAb)</li>
              <li>Vacunas y antígenos</li>
            </ul>
          </article>
          <article>
            <p class="text-justify">SERVICIO INTEGRAL</p>
            <h3>Servicios de Maquila</h3>
            <span>Contract Manufacturing</span>
            <ul>
              <li>Fabricación a terceros (CMO)</li>
              <li>Desarrollo galénico y scale-up</li>
              <li>Registro sanitario asistido</li>
              <li>Auditoría y validación BPF</li>
            </ul>
          </article>
        </div>

        <div class="service-grid reveal">
          <article>
            <h3>Plataforma Digital de Pedidos</h3>
            <p class="text-justify">Portal B2B con visibilidad de inventario en tiempo real, historial de órdenes y facturación integrada.</p>
          </article>
          <article>
            <h3>Asesoría Regulatoria COFEPRIS</h3>
            <p class="text-justify">Equipo interno para acompañar registros, renovaciones y gestión de alertas sanitarias.</p>
          </article>
          <article>
            <h3>Capacitación y Farmacovigilancia</h3>
            <p class="text-justify">Programas para equipos de ventas y soporte en reportes de eventos adversos según NOM-220.</p>
          </article>
          <article>
            <h3>Logística de Última Milla</h3>
            <p class="text-justify">Alianzas con operadores especializados para farmacias, hospitales y clínicas remotas.</p>
          </article>
        </div>
      </section>

      <section class="contact section-snap" id="contacto">
        <div class="section contact-inner">
          <div class="contact-copy reveal">
            <p class="kicker">CONTACTO</p>
            <h2>¿Listo para llevar su negocio farmacéutico al siguiente nivel?</h2>
            <p class="text-justify">
              Hablemos. Nuestro equipo comercial está listo para diseñar una propuesta personalizada que se adapte a
              sus necesidades de distribución, fabricación o maquila. Sin compromisos, con toda la transparencia que
              merece.
            </p>
          </div>

          <div class="contact-grid reveal">
            <article>
              <h3>VENTAS & COMERCIAL</h3>
              <a href="mailto:gherzig@farmasoma.com.mx">gherzig@farmasoma.com.mx</a>
              <a class="phone" href="tel:+525591862620">+52 (55) 91862620</a>
            </article>
            <article>
              <h3>ASUNTOS REGULATORIOS</h3>
              <a href="mailto:regulatorio@farmasoma.com.mx">regulatorio@farmasoma.com.mx</a>
              <a class="phone" href="tel:+525584891191">+52 (55) 84891191</a>
            </article>
            <article>
              <h3>MAQUILA & CMO</h3>
              <a href="mailto:maquila@farmasoma.com.mx">maquila@farmasoma.com.mx</a>
              <a class="phone" href="tel:+525584891191">+52 (55) 84891191</a>
            </article>
          </div>

          <div class="address-card reveal">
            <h3>Sede Principal</h3>
            <p class="text-justify">Parque Industrial Lerma · Lerma, Estado de México, México</p>
            <a href="https://www.farmasoma.com.mx" target="_blank" rel="noreferrer">www.farmasoma.com.mx</a>
          </div>

          <div class="certifications reveal" aria-label="Certificaciones y estandares">
            <span>FDA/COFEPRIS</span>
            <span>ISO 9001:2015</span>
            <span>ISO 13485</span>
            <span>GMP</span>
            <span>WHO</span>
          </div>

          <footer class="site-footer">
            <strong>Farmasoma - Donde la Ciencia, la Tecnología y la Salud Convergen.</strong>
            <span>© 2025 Farmasoma S.A. de C.V. · Todos los derechos reservados · Información confidencial de uso comercial</span>
            <a class="privacy-link" href="{{ route('privacy') }}">Aviso de privacidad</a>
          </footer>
        </div>
      </section>
    </main>

    @guest
    <dialog class="login-dialog" id="login-dialog" aria-labelledby="dialog-title" aria-describedby="dialog-intro">
      <div class="login-dialog-content">
        <button class="dialog-close" type="button" aria-label="Cerrar inicio de sesión" data-close-login>
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" /></svg>
        </button>
        <div class="login-symbol" aria-hidden="true">
          <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="10" width="14" height="11" rx="2" /><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3" /></svg>
        </div>
        <p class="kicker">FARMASOMA · HUB DE MARKETING</p>
        <h2 id="dialog-title">Iniciar sesión</h2>
        <p class="login-intro" id="dialog-intro">Ingresa tus datos para acceder a tu cuenta.</p>
        <form id="login-form" method="post" action="{{ route('login.store', [], false) }}" aria-describedby="preview-note">
          @csrf
          <div class="form-field">
            <label for="username">Usuario</label>
            <input id="username" name="username" value="{{ old('username') }}" type="text" placeholder="Ingresa tu usuario" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus />
          </div>
          <div class="form-field">
            <label for="password">Contraseña</label>
            <div class="password-field">
              <input id="password" name="password" type="password" placeholder="Ingresa tu contraseña" autocomplete="current-password" required />
              <button class="password-toggle" type="button" aria-label="Mostrar contraseña" aria-pressed="false" aria-controls="password">
                <svg class="eye-open" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" /><circle cx="12" cy="12" r="3" /></svg>
                <svg class="eye-closed" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 3 18 18M10.6 5.1 12 5c6.5 0 10 7 10 7a20 20 0 0 1-3.2 4M6.5 6.5C3.5 8.6 2 12 2 12s3.5 7 10 7a11 11 0 0 0 5.5-1.5M10 10a3 3 0 0 0 4 4" /></svg>
              </button>
            </div>
          </div>
          <button class="login-submit" type="submit">
            Iniciar sesión
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 5 7 7-7 7M5 12h14" /></svg>
          </button>
          <p class="preview-note" id="preview-note">Acceso al panel de marketing de Farmasoma. <a class="privacy-link" href="{{ route('privacy') }}" target="_blank" rel="noopener">Aviso de privacidad</a>.</p>
          <p class="login-status" id="login-status" data-state="{{ $errors->any() ? 'error' : '' }}" role="status" aria-live="polite" aria-atomic="true">{{ $errors->first() }}</p>
        </form>
      </div>
    </dialog>
    @endguest

    <script src="{{ asset('js/website.js') }}" defer></script>
    <script src="{{ asset('js/access.js') }}?v={{ filemtime(public_path('js/access.js')) }}" defer></script>
  </body>
</html>
