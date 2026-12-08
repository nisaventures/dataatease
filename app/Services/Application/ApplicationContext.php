<?php

namespace App\Services\Application;

use App\Models\Order;
use Illuminate\Database\Eloquent\Model;

/**
 * Who is filling the form and where its routes live:
 *  - applicant: via the emailed link (/apply/...)
 *  - client:    client staff on the applicant's behalf (/portal/orders/{uuid}/form/...), signed release required
 *  - staff:     Data At Ease staff in an emergency (Part 5)
 */
final class ApplicationContext
{
    public function __construct(
        public readonly Order $order,
        public readonly string $role,
        public readonly ?Model $actor,
        private readonly string $routePrefix,
        private readonly array $routeParams = [],
    ) {}

    public function route(string $name, array $params = []): string
    {
        return route($this->routePrefix.$name, $this->routeParams + $params);
    }

    public function isApplicant(): bool
    {
        return $this->role === 'applicant';
    }

    /** Where "back to the order" goes for whoever is filling the form. */
    public function orderUrl(): string
    {
        return $this->role === 'staff' ? route('ops.cases.show', $this->order) : route('portal.orders.show', $this->order);
    }

    public function releaseUrl(): string
    {
        return $this->role === 'staff' ? route('ops.cases.release', $this->order) : route('portal.orders.release', $this->order);
    }

    /** Model recorded as the author of entries, uploads and progress. */
    public function author(): Model
    {
        return $this->actor ?? $this->order->applicant;
    }
}
