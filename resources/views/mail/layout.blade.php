<!DOCTYPE html>
<html dir="ltr" lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        /* Base Styles */
        body {
            margin: 0;
            padding: 0;
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        table {
            border-spacing: 0;
            width: 100%;
        }

        td {
            padding: 0;
        }

        /* Container */
        .wrapper {
            width: 100%;
            table-layout: fixed;
            background-color: #f8f9fa;
            padding: 20px 0;
        }

        .main {
            background-color: #ffffff;
            margin: 0 auto;
            width: 100%;
            max-width: 600px;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
        }

        /* Brand Elements */
        .header {
            padding: 30px;
            text-align: center;
            border-bottom: 1px solid #f0f0f0;
        }

        .hero-image {
            width: 100%;
            height: auto;
            display: block;
            background-color: #e9f2ee;
        }

        /* Typography & Content */
        .content {
            padding: 40px 30px;
            text-align: center;
        }

        h1 {
            color: #015431;
            font-size: 24px;
            margin-bottom: 20px;
        }

        p {
            color: #555555;
            font-size: 16px;
            line-height: 1.6;
            margin-bottom: 30px;
        }

        /* App Button */
        .btn-primary {
            display: inline-block;
            background-color: #015431;
            color: #ffffff !important;
            padding: 16px 45px;
            text-decoration: none;
            border-radius: 30px;
            font-weight: bold;
            font-size: 18px;
            box-shadow: 0 4px 12px rgba(1, 84, 49, 0.2);
        }

        /* Footer */
        .footer {
            padding: 30px;
            background-color: #fcfcfc;
            text-align: center;
            border-top: 1px solid #eeeeee;
        }

        .social-icons {
            margin-bottom: 15px;
        }

        .social-icons a {
            margin: 0 8px;
            text-decoration: none;
        }

        .legal {
            font-size: 12px;
            color: #999999;
            line-height: 1.5;
        }

        @yield('styles')
    </style>
</head>

<body>
    <div class="wrapper">
        <table class="main" role="presentation">
            <tr>
                <td class="header">
                    <div style="font-size: 28px; font-weight: bold; color: #015431;">{{ config('app.name') }}</div>
                </td>
            </tr>

            <!-- <tr>
                <td>
                    <img src="https://via.placeholder.com/600x300/e9f2ee/015431?text=Notification" alt="Notification Hero" class="hero-image">
                </td>
            </tr> -->

            @hasSection('banner')
            <tr>
                <td class="banner">
                    @yield('banner')
                </td>
            </tr>
            @endif

            <tr>
                <td class="content">
                    @yield('content')
                </td>
            </tr>

            <tr>
                <td class="footer">
                    @section('footer')
                    <div class="social-icons">
                        <a href="#"><img src="https://cdn-icons-png.flaticon.com/32/733/733558.png" width="24"
                                height="24"></a>
                        <a href="#"><img src="https://cdn-icons-png.flaticon.com/32/2111/2111463.png" width="24"
                                height="24"></a>
                        <a href="#"><img src="https://cdn-icons-png.flaticon.com/32/3046/3046121.png" width="24"
                                height="24"></a>
                    </div>
                    <div class="legal">
                        <p>© {{ date('Y') }} {{ config('app.name') }}. All rights reserved.</p>
                        <p style="color: #015431;">You received this email because you are subscribed to {{ config('app.name') }}.</p>
                    </div>
                    @show
                </td>
            </tr>
        </table>
    </div>
</body>

</html>