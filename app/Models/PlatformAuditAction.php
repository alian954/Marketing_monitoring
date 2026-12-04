<?php

namespace App\Models;

enum PlatformAuditAction: string
{
    case OrganizationCreated = 'organization.created';
    case OrganizationUpdated = 'organization.updated';
    case OrganizationOpenedByPlatformAdmin = 'organization.opened_by_platform_admin';
    case OrganizationDataPurged = 'organization.data_purged';
    case ProductLifecycleUpdated = 'product.lifecycle_updated';
    case ProductPlanCreated = 'product_plan.created';
    case ProductPlanStatusUpdated = 'product_plan.status_updated';
    case SubscriptionCreated = 'subscription.created';
    case SubscriptionUpdated = 'subscription.updated';
    case SubscriptionItemCreated = 'subscription_item.created';
    case SubscriptionItemUpdated = 'subscription_item.updated';
    case MemberInvitationCreated = 'member.invitation_created';
    case MemberInvitationRevoked = 'member.invitation_revoked';
    case MemberInvitationAccepted = 'member.invitation_accepted';
    case MemberRoleUpdated = 'member.role_updated';
    case MemberClientScopeUpdated = 'member.client_scope_updated';
    case MemberPermissionsUpdated = 'member.permissions_updated';
    case MemberRevoked = 'member.revoked';
    case BillingOrderCreated = 'billing.order_created';
    case BillingOrderCanceled = 'billing.order_canceled';
    case BillingPaymentRecorded = 'billing.payment_recorded';
    case BillingRefundRecorded = 'billing.refund_recorded';
    case TrialRequested = 'trial.requested';
    case TrialApproved = 'trial.approved';
    case TrialRejected = 'trial.rejected';
    case TwoFactorEnabled = 'account.two_factor_enabled';
    case TwoFactorDisabled = 'account.two_factor_disabled';
    case TwoFactorRecoveryCodesRegenerated = 'account.two_factor_recovery_codes_regenerated';
    case TwoFactorReset = 'account.two_factor_reset';
    case AuditEventsExported = 'audit.events_exported';
    case AuditEventsPruned = 'audit.events_pruned';
    case WorkspaceDataExported = 'workspace.data_exported';

    /**
     * Prefix of actions that are kept regardless of the audit retention setting, because billing records carry statutory retention.
     */
    public const ALWAYS_RETAINED_PREFIX = 'billing.';

    public function label(): string
    {
        return match ($this) {
            self::OrganizationCreated => '建立組織',
            self::OrganizationUpdated => '更新組織設定',
            self::OrganizationOpenedByPlatformAdmin => '平台管理員進入組織',
            self::OrganizationDataPurged => '清除組織資料',
            self::ProductLifecycleUpdated => '變更產品狀態',
            self::ProductPlanCreated => '建立產品方案',
            self::ProductPlanStatusUpdated => '變更方案狀態',
            self::SubscriptionCreated => '建立訂閱合約',
            self::SubscriptionUpdated => '更新訂閱合約',
            self::SubscriptionItemCreated => '新增訂閱產品項目',
            self::SubscriptionItemUpdated => '更新訂閱產品項目',
            self::MemberInvitationCreated => '建立成員邀請',
            self::MemberInvitationRevoked => '撤銷成員邀請',
            self::MemberInvitationAccepted => '成員接受邀請',
            self::MemberRoleUpdated => '變更成員權限',
            self::MemberClientScopeUpdated => '變更成員客戶範圍',
            self::MemberPermissionsUpdated => '變更成員功能權限',
            self::MemberRevoked => '撤銷成員存取',
            self::BillingOrderCreated => '開立訂單',
            self::BillingOrderCanceled => '取消訂單',
            self::BillingPaymentRecorded => '登錄收款',
            self::BillingRefundRecorded => '登錄退款',
            self::TrialRequested => '申請產品試用',
            self::TrialApproved => '核准產品試用',
            self::TrialRejected => '婉拒產品試用',
            self::TwoFactorEnabled => '啟用雙因素驗證',
            self::TwoFactorDisabled => '停用雙因素驗證',
            self::TwoFactorRecoveryCodesRegenerated => '重新產生雙因素復原碼',
            self::TwoFactorReset => '重設雙因素驗證',
            self::AuditEventsExported => '匯出稽核紀錄',
            self::AuditEventsPruned => '清除過期稽核紀錄',
            self::WorkspaceDataExported => '匯出工作區資料',
        };
    }
}
