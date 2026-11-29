@extends('emails.orders.layout', [
    'statusText' => '✓ Porudžbina je prihvaćena',
    'statusColor' => '#1e7d4f',
    'statusBackground' => '#e3f4ea',
])

@section('intro')
    <p style="margin:0 0 10px;">Poštovani{{ ! empty($order->delivery_info['ime']) ? ' '.$order->delivery_info['ime'] : '' }},</p>
    <p style="margin:0 0 10px;">restoran je prihvatio vašu porudžbinu i počinje sa pripremom.</p>
@endsection

@if($order->ready_at || $order->preparation_time)
    @section('extra')
        @php
            $readyAt = $order->ready_at ? \Carbon\Carbon::parse($order->ready_at) : null;
        @endphp
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#faf7f2; border-radius:10px;">
            <tr>
                <td style="padding:12px 14px; font-size:14px;">
                    ⏱️ Procenjeno vreme {{ $order->order_type === 'delivery' ? 'polaska dostave' : 'za preuzimanje' }}:
                    <strong>
                        @if($readyAt){{ $readyAt->format('H:i') }}@endif
                        @if($order->preparation_time) (oko {{ $order->preparation_time }} min) @endif
                    </strong>
                </td>
            </tr>
        </table>
    @endsection
@endif
