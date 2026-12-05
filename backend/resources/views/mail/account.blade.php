<h1>SecureAuth</h1>
<p>{{ $subject }}</p>
@if($code)<p>Your code is <strong>{{ $code }}</strong>. It expires in 5 minutes.</p>@endif
@if($url)<p><a href="{{ $url }}">{{ $subject }}</a> within 15 minutes.</p>@endif
<p>If you didn't request this, review your account activity.</p>
