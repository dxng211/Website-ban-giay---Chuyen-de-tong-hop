<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('code') - @yield('title') | Hucestore</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        :root { --c: #ff523b; --d: #563434; --bg: #f8f9fa; }
        body {
            font-family: 'Be Vietnam Pro', sans-serif;
            background: radial-gradient(circle at top, #fff 0%, #ffe8e5 100%);
            color: #555;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 24px;
            text-align: center;
        }
        .brand {
            font-size: 22px;
            font-weight: 700;
            color: #333;
            text-decoration: none;
            margin-bottom: 24px;
            letter-spacing: -0.5px;
        }
        .brand span { color: var(--c); }
        .error-card {
            background: #fff;
            max-width: 480px;
            width: 100%;
            padding: 40px 32px;
            border-radius: 14px;
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.08);
        }
        .error-code {
            font-size: 72px;
            font-weight: 700;
            line-height: 1;
            color: var(--c);
            margin-bottom: 12px;
        }
        .error-title {
            font-size: 20px;
            font-weight: 600;
            color: #222;
            margin-bottom: 10px;
        }
        .error-desc {
            font-size: 14px;
            line-height: 1.6;
            color: #666;
            margin-bottom: 28px;
        }
        .actions {
            display: flex;
            gap: 12px;
            justify-content: center;
            flex-wrap: wrap;
        }
        .btn {
            display: inline-block;
            background: var(--c);
            color: #fff;
            padding: 10px 24px;
            border-radius: 30px;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            border: 1px solid var(--c);
            cursor: pointer;
            transition: background 0.3s, border-color 0.3s;
        }
        .btn:hover { background: var(--d); border-color: var(--d); }
        .btn-outline {
            background: #fff;
            color: #555;
            border-color: #ddd;
        }
        .btn-outline:hover { background: #f3f4f6; border-color: #ccc; color: #222; }
    </style>
</head>
<body>
    <a href="{{ url('/') }}" class="brand"><span>Huce</span>store</a>
    <div class="error-card">
        <div class="error-code">@yield('code')</div>
        <h1 class="error-title">@yield('title')</h1>
        <p class="error-desc">@yield('message')</p>
        <div class="actions">
            @yield('actions')
        </div>
    </div>
</body>
</html>