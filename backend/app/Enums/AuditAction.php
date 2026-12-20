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
}
