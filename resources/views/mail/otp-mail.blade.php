@extends('mail.layout')

@section('styles')
    .banner {
        background-color: #015431;
        color: #ffffff;
        padding: 20px;
        text-align: center;
    }

    .otp-code {
        display: inline-block;
        font-size: 36px;
        font-weight: bold;
        color: #015431;
        letter-spacing: 8px;
        padding: 15px 30px;
        background-color: #f0f7f3;
        border: 2px dashed #015431;
        border-radius: 8px;
        margin: 20px 0;
        user-select: all;
    }

    .copy-btn {
        display: inline-block;
        background-color: #015431;
        color: #ffffff !important;
        padding: 14px 40px;
        text-decoration: none;
        border-radius: 50px;
        font-weight: bold;
        margin-top: 10px;
        box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
    }

    .otp-footer p {
        font-size: 12px;
        color: #888888;
        margin: 0 0 10px;
    }
@endsection

@section('banner')
<h3 style="margin:0;">Your Verification Code</h3>
@endsection

@section('content')
<p style="font-size: 16px; margin-top: 0;">Hello, use the code below to verify your identity:</p>

<div class="otp-code">{{ $data['code'] }}</div>

<p style="font-size: 14px; color: #666; margin-bottom: 25px;">
    Copy the code above and click the button to return to the app.
</p>

<a href="{{ config('app.mobile_scheme') }}://verify?code={{ $data['code'] }}" class="copy-btn">Go to App</a>
@endsection

@section('footer')
<div class="otp-footer">
    <p>The code expires in {{ config('auth.code_timeout') }} minutes.</p>
    <p>© {{ date('Y') }} {{ config('app.name') }}. All rights reserved.</p>
</div>
@endsection