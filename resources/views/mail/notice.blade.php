<div style="font:16px/1.65 Arial,sans-serif;color:#141b29;max-width:540px;margin:auto;padding:25px">
 <h1 style="font:bold 28px Arial;letter-spacing:-1px">{{ $shop }}</h1>
 <h2>{{ $n->title }}</h2>
 <p>{{ $customer ? $n->body : 'There is an update for your team. Sign in to your branch workspace to review it.' }}</p>
 <a style="display:inline-block;text-decoration:none;padding:12px 22px;background:#ff7300;color:#121214" href="{{ url($n->url) }}">View update →</a>
</div>
