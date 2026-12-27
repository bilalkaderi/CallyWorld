<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>@yield('title') · CallyWorld</title>
  <link rel="stylesheet" href="{{ asset('lib/bootstrap-5.3.3/bootstrap.min.css') }}">
  @include('layouts.theme', ['area' => 'shop'])
  @yield('styles')
</head>
<body>

<nav class="navbar bg-white border-bottom">
  <div class="container">
    <a class="navbar-brand d-flex align-items-center gap-2" href="{{ url('/') }}">
      <img src="{{ asset('css/icons/pen.png') }}" width="32" height="32" alt="">
      <span class="fw-semibold">CallyWorld</span>
    </a>
  </div>
</nav>

<main class="container py-5">
  <div class="row justify-content-center">
    <div class="col-md-8 col-lg-6 text-center py-5">
      @hasSection('art')
        @yield('art')
      @else
        <p class="text-secondary fw-semibold mb-2">@yield('code')</p>
      @endif
      <h1 class="h3 mb-3">@yield('title')</h1>
      <p class="text-secondary mb-4">@yield('message')</p>
      <div class="d-flex flex-wrap justify-content-center gap-2">
        <a href="{{ url('/') }}" class="btn btn-dark">Back to the shop</a>
        @yield('actions')
      </div>
    </div>
  </div>
</main>

</body>
</html>
