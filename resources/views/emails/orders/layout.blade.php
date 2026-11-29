{{--
    Zajednički izgled emailova o porudžbini (inline stilovi – rade u Gmail-u, Outlook-u i na telefonu).
    Očekuje: $order, $statusText, $statusColor, $statusBackground, i sekciju 'intro' / 'extra'.
--}}
@php
    $rsd = fn ($value) => number_format((float) $value, 0, ',', '.').' RSD';
    $order->loadMissing(['orderProducts.product', 'restaurant']);
    $hasItemPrices = $order->orderProducts->every(fn ($item) => $item->line_total !== null);
    $isDelivery = $order->order_type === 'delivery';
@endphp
<!DOCTYPE html>
<html lang="sr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mister Wang</title>
</head>
<body style="margin:0; padding:0; background:#f7f4ef; font-family:-apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color:#1c1c1e;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f7f4ef;">
    <tr>
        <td align="center" style="padding:24px 12px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px; background:#ffffff; border-radius:14px; overflow:hidden;">

                {{-- Zaglavlje --}}
                <tr>
                    <td style="background:#1c1c1e; padding:18px 24px;">
                        <img src="{{ rtrim(config('app.url'), '/') }}/assets/logo.png" alt="" width="36" height="36" style="vertical-align:middle; border-radius:8px; border:0;">
                        <span style="color:#ffffff; font-size:18px; font-weight:800; vertical-align:middle; margin-left:8px;">Mister Wang</span>
                    </td>
                </tr>

                {{-- Status --}}
                <tr>
                    <td style="padding:24px 24px 8px;">
                        <span style="display:inline-block; padding:6px 14px; border-radius:999px; background:{{ $statusBackground }}; color:{{ $statusColor }}; font-size:13px; font-weight:700;">
                            {{ $statusText }}
                        </span>
                        <h1 style="font-size:22px; line-height:1.3; margin:14px 0 6px;">Porudžbina #{{ $order->id }}</h1>
                        <p style="margin:0; color:#4a4a4f; font-size:15px;">
                            {{ $order->restaurant->name ?? 'Mister Wang' }} · {{ $isDelivery ? 'Dostava' : 'Preuzimanje' }}
                        </p>
                    </td>
                </tr>

                <tr>
                    <td style="padding:8px 24px 0; font-size:15px; line-height:1.55; color:#1c1c1e;">
                        @yield('intro')
                    </td>
                </tr>

                @hasSection('extra')
                    <tr>
                        <td style="padding:12px 24px 0;">
                            @yield('extra')
                        </td>
                    </tr>
                @endif

                {{-- Pregled porudžbine --}}
                <tr>
                    <td style="padding:20px 24px 8px;">
                        <h2 style="font-size:15px; margin:0 0 8px;">Pregled porudžbine</h2>
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;">
                            @foreach($order->orderProducts as $item)
                                <tr>
                                    <td style="padding:8px 0; border-bottom:1px solid #eee7dc;">
                                        <strong style="color:#c62828;">{{ $item->quantity }}×</strong>
                                        {{ $item->product->name ?? 'Proizvod' }}
                                        @if(is_array($item->details) && ! empty($item->details['spice']))
                                            <div style="color:#4a4a4f; font-size:12px;">Ljutina: {{ $item->details['spice'] }}</div>
                                        @endif
                                    </td>
                                    <td align="right" style="padding:8px 0; border-bottom:1px solid #eee7dc; white-space:nowrap; font-weight:600;">
                                        @if($item->line_total !== null)
                                            {{ $rsd($item->line_total) }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            @if($isDelivery && (float) $order->delivery_price > 0)
                                <tr>
                                    <td style="padding:8px 0; color:#4a4a4f;">Dostava{{ $order->delivery_zone ? ' ('.$order->delivery_zone.')' : '' }}</td>
                                    <td align="right" style="padding:8px 0; white-space:nowrap;">{{ $rsd($order->delivery_price) }}</td>
                                </tr>
                            @endif
                            <tr>
                                <td style="padding:12px 0 0; font-size:16px; font-weight:800;">Ukupno</td>
                                <td align="right" style="padding:12px 0 0; font-size:16px; font-weight:800; white-space:nowrap;">{{ $rsd($order->total_price) }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>

                <tr>
                    <td style="padding:20px 24px 24px;">
                        <a href="{{ rtrim(config('app.url'), '/') }}/profile/orders"
                           style="display:inline-block; background:#c62828; color:#ffffff; text-decoration:none; font-weight:700; padding:12px 20px; border-radius:999px; font-size:14px;">
                            Moje narudžbine
                        </a>
                    </td>
                </tr>

                <tr>
                    <td style="padding:16px 24px; background:#faf7f2; color:#77777c; font-size:12px; line-height:1.5;">
                        Ovaj email je poslat automatski jer ste poručili na sajtu Mister Wang. Ne odgovarajte na ovu poruku.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
