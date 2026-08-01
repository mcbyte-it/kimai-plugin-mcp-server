<?php

namespace KimaiPlugin\McpBundle\Tools;

use App\Customer\CustomerService;
use KimaiPlugin\McpBundle\Mcp\EntityFormatter;
use KimaiPlugin\McpBundle\Mcp\ToolInterface;
use KimaiPlugin\McpBundle\Mcp\ToolResult;
use Symfony\Bundle\SecurityBundle\Security;

final class CreateCustomer implements ToolInterface
{
    public function __construct(
        private readonly CustomerService $customerService,
        private readonly EntityFormatter $formatter,
        private readonly Security $security
    ) {
    }

    public function getName(): string
    {
        return 'create_customer';
    }

    public function getDescription(): string
    {
        return 'Create a new Kimai customer (client). Check list_customers first — Kimai allows '
            . 'duplicate customer names, so this will happily create a second "Acme" if one exists. '
            . 'To set up a customer, project and activities together, prefer setup_workspace.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string', 'description' => 'Customer name.'],
                'country' => ['type' => 'string', 'description' => 'Two-letter ISO country code, e.g. "DE". Defaults to the Kimai system setting.'],
                'currency' => ['type' => 'string', 'description' => 'Three-letter ISO currency code, e.g. "EUR". Defaults to the Kimai system setting.'],
                'timezone' => ['type' => 'string', 'description' => 'PHP timezone identifier, e.g. "Europe/Berlin". Defaults to the Kimai system setting.'],
            ],
            'required' => ['name'],
        ];
    }

    public function execute(array $arguments): ToolResult
    {
        if (!$this->security->isGranted('create_customer')) {
            return ToolResult::error('Permission denied — your Kimai user may not create customers.');
        }

        $customer = $this->customerService->createNewCustomer((string) $arguments['name']);

        if (isset($arguments['country'])) {
            $customer->setCountry((string) $arguments['country']);
        }
        if (isset($arguments['currency'])) {
            $customer->setCurrency((string) $arguments['currency']);
        }
        if (isset($arguments['timezone'])) {
            $customer->setTimezone((string) $arguments['timezone']);
        }

        $this->customerService->saveCustomer($customer);

        return ToolResult::success(['customer' => $this->formatter->customer($customer)]);
    }
}
