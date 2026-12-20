<?php

declare(strict_types=1);

namespace App\Enums;

enum AuditEntityType: string
{
    case Farm = 'farm';
    case Raft = 'raft';
    case VerificationRequest = 'verification_request';
    case VerificationDocument = 'verification_document';
    case SupplyListing = 'supply_listing';
    case Rfq = 'rfq';
    case Quotation = 'quotation';
    case Order = 'order';
    case OrderSettlement = 'order_settlement';
    case OrderPayment = 'order_payment';
    case Area = 'area';
    case LobsterSpecies = 'lobster_species';
    case SizeGrade = 'size_grade';
    case PurchaseRequest = 'purchase_request';
    case User = 'user';
}
