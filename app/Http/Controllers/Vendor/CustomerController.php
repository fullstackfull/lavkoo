<?php

namespace App\Http\Controllers\Vendor;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\PasswordResetRepositoryInterface;
use App\Enums\PagedList;
use App\Events\CustomerRegistrationEvent;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Vendor\CustomerRequest;
use App\Repositories\ShippingAddressRepository;
use App\Services\CustomerService;
use App\Services\Marketplace\CustomersASellerMayServe;
use App\Services\PasswordResetService;
use App\Services\ShippingAddressService;
use App\Traits\EmailTemplateTrait;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerController extends BaseController
{
    use EmailTemplateTrait;

    public function __construct(
        private readonly CustomerRepositoryInterface      $customerRepo,
        private readonly PasswordResetRepositoryInterface $passwordResetRepo,
        private readonly PasswordResetService             $passwordResetService,
        private readonly ShippingAddressRepository        $shippingAddressRepo,
        private readonly ShippingAddressService           $shippingAddressService,

    )
    {
    }

    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        // TODO: Implement index() method.
    }

    public function getList(Request $request): JsonResponse
    {
        $customers = $this->customerRepo->getCustomerNameList(
            request: $request,
            dataLimit: PagedList::sizeOrTheShopsDefault(),
            servedBySeller: app(CustomersASellerMayServe::class)->panelSeller(),
        );
        return response()->json($customers);
    }

    public function add(CustomerRequest $request, CustomerService $customerService): JsonResponse
    {
        try {
            $addressData = $this->shippingAddressService->getAddAddressData(request: $request, customerId: null, addressType: 'home');
        } catch (ValidationException $exception) {
            return response()->json(['errors' => $this->validationErrors($exception)], 422);
        }

        $token = Str::random(120);
        $this->passwordResetRepo->add($this->passwordResetService->getAddData(identity: $request['phone'], token: $token, userType: 'customer'));
        $mayServe = app(CustomersASellerMayServe::class);
        $this->customerRepo->add(array_merge(
            $customerService->getCustomerData(request: $request),
            Arr::only($addressData, ['city', 'country']),
            $mayServe->markOfTheShopThatAdds(sellerId: $mayServe->panelSeller()),
        ));
        $customer = $this->customerRepo->getFirstWhere(params: ['email' => $request['email']]);
        $this->shippingAddressRepo->add(array_merge($addressData, ['customer_id' => $customer['id']]));
        $resetRoute = route('customer.auth.recover-password');
        $data = [
            'userName' => $request['f_name'],
            'userType' => 'customer',
            'templateName' => 'registration-from-pos',
            'subject' => translate('Customer_Registration_Successfully_Completed'),
            'title' => translate('welcome_to') . ' ' . getWebConfig(name: 'company_name') . '!',
            'resetPassword' => $resetRoute,
            'message' => translate('thank_you_for_joining') . ' ' . getWebConfig(name: 'company_name') . '.' . translate('if_you_want_to_become_a_registered_customer_then_reset_your_password_below_by_using_this_phone') . ' ' . ($request['phone']) . '.' . translate('then_you’ll_be_able_to_explore_the_website_and_app_as_a_registered_customer') . '.',
        ];
        event(new CustomerRegistrationEvent(email: $request['email'], data: $data));
        return response()->json(['success' => true, 'message' => translate('customer_added_successfully')]);
    }

    /**
     * The address errors in the shape the add-customer form's script reads: one entry per field, naming the input.
     *
     * @return list<array{error_code: string, message: string}>
     */
    private function validationErrors(ValidationException $exception): array
    {
        return array_values(array_map(
            static fn (string $field, array $messages): array => ['error_code' => $field, 'message' => $messages[0]],
            array_keys($exception->errors()),
            $exception->errors(),
        ));
    }
}
