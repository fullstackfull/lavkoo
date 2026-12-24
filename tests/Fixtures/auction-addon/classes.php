<?php

/*
 * The names of the Auction add-on that the platform's own payment hooks use, and nothing else of it. The add-on is sold apart and is in no commit of this
 * repository (CLAUDE.md, "Modules"), so what the hooks do with a commission is proved over these. Each class holds what the hooks ask of it and no more.
 */

namespace Modules\Auction\app\Models {
    use Illuminate\Database\Eloquent\Model;

    class AuctionProduct extends Model
    {
        protected $guarded = [];
    }

    class AuctionTransaction extends Model
    {
        protected $guarded = [];
    }

    class AuctionCommissionPayment extends Model
    {
        protected $guarded = [];
    }
}

namespace Modules\Auction\app\Enums {
    final class TransactionType
    {
        public const COMMISSION_PAYMENT = 'commission_payment';
    }

    final class PaymentStatus
    {
        public const PAID = 'paid';

        public const DENIED = 'denied';
    }

    final class CommissionPaymentStatus
    {
        public const PAID = 'paid';
    }

    final class OwnerType
    {
        public const SELLER = 'seller';
    }
}

namespace Modules\Auction\app\Events {
    use Illuminate\Foundation\Events\Dispatchable;

    final class AuctionCommissionPaymentVerifiedEvent
    {
        use Dispatchable;

        public function __construct(public object $auctionProduct)
        {
        }
    }
}
