<?php

declare(strict_types=1);

namespace App\Enums;

enum AuditAction: string
{
    case FarmVerificationSubmit = 'farm.verification.submit';
    case FarmVerificationApprove = 'farm.verification.approve';
    case FarmVerificationReject = 'farm.verification.reject';
    case FarmVerificationDocumentView = 'farm.verification.document.view';
    case FarmUpdatedAfterVerified = 'farm.updated_after_verified';
    case RaftDeactivated = 'raft.deactivated';
    case ListingReturnedToPendingReview = 'listing.returned_to_pending_review';
    case ListingApprove = 'listing.approve';
    case ListingReject = 'listing.reject';
    case ListingHide = 'listing.hide';
    case ListingUnhide = 'listing.unhide';
    case RfqCreate = 'rfq.create';
    case RfqReject = 'rfq.reject';
    case RfqCancel = 'rfq.cancel';
    case RfqExpire = 'rfq.expire';
    case RfqContactView = 'rfq.contact.view';
    case RfqAdminView = 'rfq.admin.view';
    case QuotationCreate = 'quotation.create';
    case QuotationCounter = 'quotation.counter';
    case QuotationReject = 'quotation.reject';
    case QuotationExpire = 'quotation.expire';
    case QuotationConfirm = 'quotation.confirm';
    case OrderCreate = 'order.create';
    case OrderConfirm = 'order.confirm';
    case OrderStart = 'order.start';
    case OrderDeliver = 'order.deliver';
    case OrderComplete = 'order.complete';
    case OrderCancel = 'order.cancel';
    case OrderSettlementRecord = 'order.settlement.record';
    case OrderSettlementConfirm = 'order.settlement.confirm';
    case OrderSettlementDispute = 'order.settlement.dispute';
    case OrderPaymentDeclare = 'order.payment.declare';
    case OrderPaymentConfirm = 'order.payment.confirm';
    case OrderPaymentDispute = 'order.payment.dispute';
    case OrderAdminView = 'order.admin.view';
    case UserLock = 'user.lock';
    case UserUnlock = 'user.unlock';
    case CatalogCreate = 'catalog.create';
    case CatalogUpdate = 'catalog.update';
    case PurchaseRequestCreate = 'purchase_request.create';
    case PurchaseRequestRespond = 'purchase_request.respond';
    case PurchaseRequestClose = 'purchase_request.close';
    case PurchaseRequestCancel = 'purchase_request.cancel';
}
