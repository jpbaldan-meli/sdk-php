<?php

namespace MercadoPago\Resources\Payment;

use MercadoPago\Serialization\Mapper;

/**
 * Represents gateway reference identifiers from the card network.
 *
 * Returned in `expanded.gateway.reference` when the request sends the header
 * `X-Expand-Response-Nodes: gateway.reference`. Resend these values in
 * `point_of_interaction.transaction_data.network_data` on later
 * credential-on-file charges.
 */
class ExpandedGatewayReference
{
    use Mapper;

    /** Unique transaction identifier assigned by the card network (e.g. Visa, Mastercard). Resend as `network_data.transaction_id`. */
    public ?string $network_transaction_id;

    /** Transaction link identifier assigned by the card network (Mastercard); null when the network does not return it (e.g. Visa). Resend as `network_data.transaction_link_id`. */
    public ?string $network_transaction_link_id = null;

    /**
     * @var NetworkData|array|null Card-network identifiers returned by the gateway.
     * @deprecated The API returns network_transaction_id and network_transaction_link_id flat in this node and does not send network_data; kept for compatibility.
     */
    public array|object|null $network_data;

    private $map = [
        "network_data" => "MercadoPago\\Resources\\Payment\\NetworkData",
    ];

    public function getMap(): array
    {
        return $this->map;
    }
}
