{{-- Where an order stands, as a mark and a word. --}}
@if($order['order_status']=='failed' || $order['order_status']=='canceled')
    <span class="lk-state is-back"><x-lk.icon :name="$order['order_status'] == 'failed' ? 'undo' : 'close-circle'" />{{ translate($order['order_status'] =='failed' ? 'failed_to_deliver' : $order['order_status']) }}</span>
@elseif($order['order_status']=='confirmed' || $order['order_status']=='processing' || $order['order_status']=='delivered')
    <span class="lk-state is-good"><x-lk.icon :name="['confirmed' => 'check', 'processing' => 'archive'][$order['order_status']] ?? 'check-circle'" />{{ translate($order['order_status']=='processing' ? 'packaging' : $order['order_status']) }}</span>
@else
    <span class="lk-state {{ $order['order_status'] === 'returned' ? 'is-back' : 'is-waiting' }}"><x-lk.icon :name="['out_for_delivery' => 'truck', 'returned' => 'undo'][$order['order_status']] ?? 'clock'" />{{ translate($order['order_status']) }}</span>
@endif
