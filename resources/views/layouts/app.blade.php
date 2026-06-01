<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'TR Result System')</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #f4f6f9; color: #333; }
        nav {
            background: #1a3c5e;
            padding: 12px 24px;
            display: flex;
            align-items: center;
            gap: 24px;
        }
        nav a {
            color: #fff;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            padding: 6px 14px;
            border-radius: 4px;
            transition: background 0.2s;
        }
        nav a:hover, nav a.active { background: #2d6ba4; }
        nav .brand { font-size: 18px; font-weight: 700; color: #fff; margin-right: auto; }
        .container { max-width: 1400px; margin: 0 auto; padding: 24px; }
        .card {
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            padding: 24px;
            margin-bottom: 20px;
        }
        .card-title {
            font-size: 18px;
            font-weight: 700;
            color: #1a3c5e;
            margin-bottom: 16px;
            padding-bottom: 12px;
            border-bottom: 2px solid #e8edf2;
        }
        .btn {
            display: inline-block;
            padding: 8px 20px;
            border-radius: 4px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            border: none;
            text-decoration: none;
        }
        .btn-primary { background: #2d6ba4; color: #fff; }
        .btn-primary:hover { background: #1a3c5e; }
        .btn-success { background: #28a745; color: #fff; }
        .btn-success:hover { background: #218838; }
        .alert {
            padding: 12px 16px;
            border-radius: 4px;
            margin-bottom: 16px;
            font-size: 14px;
        }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger  { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; color: #555; }
        .form-control {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid #cdd4db;
            border-radius: 4px;
            font-size: 14px;
        }
        .form-control:focus { outline: none; border-color: #2d6ba4; box-shadow: 0 0 0 2px rgba(45,107,164,0.15); }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th {
            background: #1a3c5e;
            color: #fff;
            padding: 10px 8px;
            text-align: center;
            font-weight: 600;
            font-size: 12px;
        }
        td { padding: 8px; text-align: center; border-bottom: 1px solid #e8edf2; }
        tr:hover td { background: #f0f5fa; }
        tr:nth-child(even) td { background: #f9fafc; }
        tr:nth-child(even):hover td { background: #e8f0f8; }
        .text-left { text-align: left; }
    </style>
</head>
<body>
    <nav>
        <span class="brand">TR Result System</span>
        <a href="{{ route('upload.index') }}" class="{{ request()->routeIs('upload.*') ? 'active' : '' }}">Upload CSV</a>
        <a href="{{ route('results.index') }}" class="{{ request()->routeIs('results.*') ? 'active' : '' }}">Results</a>
        <a href="{{ route('subjects.config') }}" class="{{ request()->routeIs('subjects.*') ? 'active' : '' }}">Subject Config</a>
        <a href="{{ route('trgen.index') }}" class="{{ request()->routeIs('trgen.*') ? 'active' : '' }}">Generate TR</a>
    </nav>
    <div class="container">
        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">
                @foreach($errors->all() as $err)
                    <div>{{ $err }}</div>
                @endforeach
            </div>
        @endif
        @yield('content')
    </div>
</body>
</html>
