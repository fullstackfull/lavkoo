<?php

namespace Tests\Feature\Odoo\Engine;

use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooConnections;
use Tests\Feature\SalesChannels\AdminSalesChannelsTestCase;

/** A connection of the shops is kept beside the marketplaces. Their pages open with it there, and its own name leads to the centre. */
class TheChannelPagesKnowAConnectionOfTheShopsTest extends AdminSalesChannelsTestCase
{
    public function test_the_pages_open_and_lead_to_the_centre(): void
    {
        $account = new SalesChannelAccount();
        $account->forceFill(['channel' => OdooConnections::SHOP_CHANNEL, 'name' => 'Gulf shops', 'enabled' => true])->save();

        foreach (['index', 'orders.index', 'products.index', 'inventory.index', 'routing.index', 'logs.index', 'attention'] as $page) {
            $this->get(route('admin.sales-channels.' . $page))->assertOk();
        }
        $this->get(route('admin.sales-channels.index'))->assertSee('Gulf shops');
        $this->get(route('admin.sales-channels.accounts.show', $account->id))->assertRedirect(route('admin.accounting.odoo.shops.connections.show', $account->id));
    }
}
