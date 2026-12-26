@extends('mail.layout')

@section('content')
<div class="email-content">

    <h1>Your vendor account is ready</h1>

    <p>Hello <strong>{{ $data['name'] }}</strong>, use these details to log in to {{ config('app.name') }}:</p>

    <div style="background-color: #f0f7f3; border-radius: 8px; padding: 20px; margin-bottom: 30px;">
        <p style="margin: 0 0 10px;"><strong>Username:</strong> {{ $data['username'] }}</p>
        <p style="margin: 0;"><strong>Password:</strong> {{ $data['password'] }}</p>
    </div>

    <p>Please change your password after you log in for the first time.</p>

</div>
@endsection
