@extends('emails.orders.layout', [
    'statusText' => 'Porudžbina nije prihvaćena',
    'statusColor' => '#b42323',
    'statusBackground' => '#fdecec',
])

@section('intro')
    <p style="margin:0 0 10px;">Poštovani{{ ! empty($order->delivery_info['ime']) ? ' '.$order->delivery_info['ime'] : '' }},</p>
    <p style="margin:0 0 10px;">nažalost, restoran trenutno nije mogao da prihvati vašu porudžbinu. Izvinjavamo se zbog neprijatnosti.</p>
@endsection

@section('extra')
    @if($order->rejection_reason)
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fdf3f3; border-radius:10px;">
            <tr>
                <td style="padding:12px 14px; font-size:14px; color:#7f2a2a;">
                    <strong>Razlog:</strong> {{ $order->rejection_reason }}
                </td>
            </tr>
        </table>
    @endif
    <p style="margin:12px 0 0; font-size:14px; color:#4a4a4f;">
        Rado ćemo vas ugostiti sledeći put – možete poručiti ponovo u bilo kom trenutku.
    </p>
@endsection
