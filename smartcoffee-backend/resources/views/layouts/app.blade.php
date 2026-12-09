<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>@yield('titulo', 'SmartCoffee UDC')</title>
  <link rel="icon" type="image/png" href="/img/favicon.png" />
  <link rel="stylesheet" href="/css/smartcoffee.css" />
  @stack('head')
</head>
<body>
  <header class="topbar">
    <a class="topbar-brand" href="/">
      <div class="brand-avatar">
        <img src="/img/mascota_taza_asomada.png" alt="SmartCoffee UDC" />
      </div>
      <div>
        <div class="brand-title">@yield('header_titulo', 'SmartCoffee UDC')</div>
        <div class="brand-subtitle">@yield('header_subtitulo', 'Cafetería Sede Piedra de Bolívar · Universidad de Cartagena')</div>
      </div>
    </a>
    <div class="topbar-right">
      @yield('header_extra')
      <span id="ws-status-badge" class="badge-ws hidden"><span class="dot"></span> Conectando...</span>
      <div id="topbar-user-area" style="display:flex;align-items:center;gap:8px;"></div>
    </div>
  </header>

  <main>
    @yield('contenido')
  </main>

  <div id="toast-container"></div>

  <script src="/js/comunicacion.js"></script>
  @stack('scripts')
</body>
</html>
