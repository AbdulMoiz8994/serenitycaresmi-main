<?php

namespace App\Services\Payroll\DTO;

/**
 * Normalized payroll payment shared by CSV upload and (future) external API.
 * Persists into PayRecord — never a parallel import table.
 */
class PayrollPaymentDto
{
    public function __construct(
        public readonly ?int $employeeId,
        public readonly ?string $externalEmployeeId,
        public readonly ?string $employeeName,
        public readonly ?int $clientId,
        public readonly string $periodKey,
        public readonly ?string $payPeriodStart,
        public readonly ?string $payPeriodEnd,
        public readonly bool $multiMonthPeriod,
        public readonly ?string $paidDate,
        public readonly ?float $hours,
        public readonly ?float $rate,
        public readonly float $gross,
        public readonly ?float $net,
        public readonly ?string $payMethod,
        public readonly ?string $checkNumber,
        public readonly ?string $externalPaycheckId,
        public readonly ?string $earningsDetail,
        public readonly ?string $flags,
        public readonly ?string $notes,
        public readonly ?string $pdfPath,
        public readonly string $source,
        public readonly int $sourceLine = 0,
    ) {}

    public function toArray(): array
    {
        return [
            'employee_id' => $this->employeeId,
            'external_employee_id' => $this->externalEmployeeId,
            'employee_name' => $this->employeeName,
            'client_id' => $this->clientId,
            'period_key' => $this->periodKey,
            'pay_period_start' => $this->payPeriodStart,
            'pay_period_end' => $this->payPeriodEnd,
            'multi_month_period' => $this->multiMonthPeriod,
            'paid_date' => $this->paidDate,
            'hours' => $this->hours,
            'rate' => $this->rate,
            'gross' => $this->gross,
            'net' => $this->net,
            'pay_method' => $this->payMethod,
            'check_number' => $this->checkNumber,
            'external_paycheck_id' => $this->externalPaycheckId,
            'earnings_detail' => $this->earningsDetail,
            'flags' => $this->flags,
            'notes' => $this->notes,
            'pdf_path' => $this->pdfPath,
            'source' => $this->source,
            'source_line' => $this->sourceLine,
        ];
    }

    /** @param  array<string, mixed>  $a */
    public static function fromArray(array $a): self
    {
        return new self(
            employeeId: isset($a['employee_id']) && $a['employee_id'] !== null && $a['employee_id'] !== ''
                ? (int) $a['employee_id']
                : null,
            externalEmployeeId: isset($a['external_employee_id']) && $a['external_employee_id'] !== null && $a['external_employee_id'] !== ''
                ? (string) $a['external_employee_id']
                : null,
            employeeName: isset($a['employee_name']) && $a['employee_name'] !== null && $a['employee_name'] !== ''
                ? (string) $a['employee_name']
                : null,
            clientId: isset($a['client_id']) && $a['client_id'] !== null && $a['client_id'] !== ''
                ? (int) $a['client_id']
                : null,
            periodKey: (string) ($a['period_key'] ?? ''),
            payPeriodStart: isset($a['pay_period_start']) && $a['pay_period_start'] !== null && $a['pay_period_start'] !== ''
                ? (string) $a['pay_period_start']
                : null,
            payPeriodEnd: isset($a['pay_period_end']) && $a['pay_period_end'] !== null && $a['pay_period_end'] !== ''
                ? (string) $a['pay_period_end']
                : null,
            multiMonthPeriod: (bool) ($a['multi_month_period'] ?? false),
            paidDate: isset($a['paid_date']) && $a['paid_date'] !== null && $a['paid_date'] !== ''
                ? (string) $a['paid_date']
                : null,
            hours: isset($a['hours']) && $a['hours'] !== null && $a['hours'] !== '' ? (float) $a['hours'] : null,
            rate: isset($a['rate']) && $a['rate'] !== null && $a['rate'] !== '' ? (float) $a['rate'] : null,
            gross: (float) ($a['gross'] ?? 0),
            net: isset($a['net']) && $a['net'] !== null && $a['net'] !== '' ? (float) $a['net'] : null,
            payMethod: isset($a['pay_method']) && $a['pay_method'] !== null && $a['pay_method'] !== ''
                ? (string) $a['pay_method']
                : null,
            checkNumber: isset($a['check_number']) && $a['check_number'] !== null && $a['check_number'] !== ''
                ? (string) $a['check_number']
                : null,
            externalPaycheckId: isset($a['external_paycheck_id']) && $a['external_paycheck_id'] !== null && $a['external_paycheck_id'] !== ''
                ? (string) $a['external_paycheck_id']
                : null,
            earningsDetail: isset($a['earnings_detail']) && $a['earnings_detail'] !== null && $a['earnings_detail'] !== ''
                ? (string) $a['earnings_detail']
                : null,
            flags: isset($a['flags']) && $a['flags'] !== null && $a['flags'] !== '' ? (string) $a['flags'] : null,
            notes: isset($a['notes']) && $a['notes'] !== null && $a['notes'] !== '' ? (string) $a['notes'] : null,
            pdfPath: isset($a['pdf_path']) && $a['pdf_path'] !== null && $a['pdf_path'] !== ''
                ? (string) $a['pdf_path']
                : null,
            source: (string) ($a['source'] ?? ''),
            sourceLine: (int) ($a['source_line'] ?? 0),
        );
    }
}
