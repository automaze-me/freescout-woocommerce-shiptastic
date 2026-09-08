<div class="panel-heading">
    <h4 class="panel-title">
        <a data-toggle="collapse" href=".wcst-collapse-shipments">
            {{ __("Shipments") }}
            <b class="caret"></b>
        </a>
    </h4>
</div>
<div class="wcst-collapse-shipments panel-collapse collapse in">
    <div class="panel-body">
        <div class="sidebar-block-header2"><strong>{{ __("Shipments") }}</strong> (<a data-toggle="collapse" href=".wcst-collapse-shipments">{{ __('close') }}</a>)</div>
        <div id="wcst-loader">
            <img src="{{ asset('img/loader-tiny.gif') }}" />
        </div>
        <div class="wcst-error text-danger small"></div>

        @if (!$load)
            @if (count($groups))
                <ul class="sidebar-block-list wcst-list">
                    @foreach ($groups as $group)
                        <li>
                            <div><strong>#{{ $group['number'] }}</strong></div>
                            @if ($group['error'])
                                <div><small class="text-danger">{{ __("Shipments could not be loaded") }}</small></div>
                            @elseif (!count($group['shipments']))
                                <div><small class="text-help">{{ __("No shipments") }}</small></div>
                            @else
                                @foreach ($group['shipments'] as $shipment)
                                    <div class="wcst-shipment">
                                        <div>
                                            <a href="{{ $shipment['edit_url'] }}" target="_blank" rel="noopener noreferrer">#{{ $shipment['number'] }}</a>
                                            <span class="pull-right {{ $shipment['status_class'] }}">{{ __($shipment['status_label']) }}</span>
                                        </div>
                                        @if ($shipment['carrier'] || $shipment['date_sent'])
                                            <div>
                                                <small class="text-help">{{ $shipment['carrier'] }}@if ($shipment['carrier'] && $shipment['date_sent']) · @endif @if ($shipment['date_sent']){{ \WooCommerce::formatDate($shipment['date_sent']) }}@endif</small>
                                            </div>
                                        @endif
                                        @if ($shipment['tracking_id'])
                                            <div>
                                                <small>{{ __("Tracking") }}:
                                                    @if ($shipment['tracking_url'])
                                                        <a href="{{ $shipment['tracking_url'] }}" target="_blank" rel="noopener noreferrer">{{ $shipment['tracking_id'] }}</a>
                                                    @else
                                                        {{ $shipment['tracking_id'] }}
                                                    @endif
                                                </small>
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            @endif
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="text-help margin-top-10 wcst-empty">{{ __("No shipments found") }}</div>
            @endif
        @endif

        <div class="margin-top-10 wcst-refresh small">
            <a href="#" class="sidebar-block-link"><i class="glyphicon glyphicon-refresh"></i> {{ __("Refresh") }}</a>
        </div>
    </div>
</div>
