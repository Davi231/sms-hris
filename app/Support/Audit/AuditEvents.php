<?php

namespace App\Support\Audit;

/**
 * Registri event audit (AUD-001). Setiap aksi yang dicatat AuditLogger harus terdaftar di sini
 * (dijaga test). Domain = segmen pertama nama aksi; dipakai sebagai "objek audit" pada scope akses.
 */
final class AuditEvents
{
    /** Awalan aksi yang termasuk security log (AUD-002): percobaan login/MFA/daftar dan penolakan akses. */
    public const SECURITY_PREFIXES = ['auth.login', 'auth.mfa', 'auth.register', 'auth.password.change_failed', 'access.denied', 'rbac.grant.denied'];

    /** @return list<string> */
    public static function domains(): array
    {
        return ['auth', 'rbac', 'access', 'approval', 'notification', 'audit', 'config', 'document', 'org', 'employee', 'client', 'project', 'site', 'assignment', 'manpower', 'shift', 'attendance', 'leave', 'overtime', 'form', 'work', 'kpi', 'performance', 'assessment', 'contract', 'onboarding', 'benefit', 'tax', 'payroll', 'reimbursement', 'asset', 'offboarding', 'training', 'billing', 'rpt', 'dash', 'hlp', 'recruitment', 'career'];
    }

    /** @return list<string> */
    public static function actions(): array
    {
        return [
            // access (evaluator)
            'access.critical', 'access.denied',
            // auth
            'auth.account.activated', 'auth.account.created', 'auth.account.deactivated', 'auth.login', 'auth.login.failed', 'auth.logout',
            'auth.mfa.enroll.failed', 'auth.mfa.enrolled', 'auth.mfa.failed', 'auth.mfa.verified',
            'auth.password.change_failed', 'auth.password.changed', 'auth.password.reset_by_admin', 'auth.register', 'auth.register.honeypot',
            // rbac
            'rbac.assignment.approved', 'rbac.assignment.created', 'rbac.assignment.rejected', 'rbac.assignment.revoked', 'rbac.bootstrap',
            'rbac.grant.denied', 'rbac.preview', 'rbac.role.created', 'rbac.role.revoked', 'rbac.role.version.activated',
            'rbac.role.version.reviewed', 'rbac.role.version.saved',
            // approval (APR)
            'approval.submitted', 'approval.approved', 'approval.rejected', 'approval.returned', 'approval.cancelled', 'approval.step.decided',
            'approval.fallback.used', 'approval.delegation.created', 'approval.delegation.revoked', 'approval.workflow.saved', 'approval.workflow.activated',
            // notification (NTF)
            'notification.delivery.dead_letter', 'notification.delivery.retried', 'notification.preference.changed',
            // config (CFG)
            'config.approved', 'config.draft.saved', 'config.import.applied', 'config.import.previewed', 'config.returned', 'config.rollback.created', 'config.validated',
            // document (DOC)
            'document.archived', 'document.downloaded', 'document.finalized', 'document.previewed', 'document.rejected', 'document.scan.failed', 'document.scanned', 'document.uploaded', 'document.version.uploaded',
            // organization (ORG)
            'org.position.saved', 'org.supervisor.saved', 'org.unit.saved',
            // employee (EMP)
            'employee.account.linked', 'employee.activated', 'employee.change.applied', 'employee.change.submitted', 'employee.created', 'employee.deactivated', 'employee.employment.changed',
            'employee.import.applied', 'employee.import.previewed', 'employee.profile.updated', 'employee.sensitive.revealed', 'employee.validated',
            // client (CLI)
            'client.activated', 'client.contact.saved', 'client.created', 'client.deactivated', 'client.updated',
            // project (PRO)
            'project.activated', 'project.closed', 'project.closing', 'project.created', 'project.quota.saved', 'project.site.linked', 'project.site.unlinked', 'project.updated',
            // site (SITE)
            'site.activated', 'site.created', 'site.deactivated', 'site.geofence.published', 'site.region.saved', 'site.updated',
            // assignment (ASN)
            'assignment.cancelled', 'assignment.created', 'assignment.employee.looked_up', 'assignment.end_changed', 'assignment.mutated',
            // manpower (MAN)
            'manpower.approved', 'manpower.cancelled', 'manpower.closed', 'manpower.linked', 'manpower.saved', 'manpower.unlinked',
            // shift (SHF)
            'shift.bulk.applied', 'shift.correction.approved', 'shift.correction.submitted', 'shift.draft.discarded', 'shift.draft.saved', 'shift.exception.deactivated', 'shift.exception.saved', 'shift.import.applied', 'shift.import.previewed', 'shift.pattern.deactivated', 'shift.pattern.saved', 'shift.published', 'shift.template.deactivated', 'shift.template.saved',
            // attendance (ATT)
            'attendance.clocked', 'attendance.correction.approved', 'attendance.correction.submitted', 'attendance.exported', 'attendance.import.applied', 'attendance.import.previewed', 'attendance.policy.saved', 'attendance.refused', 'attendance.rejected', 'attendance.validated', 'attendance.photo.viewed', 'attendance.evidence.viewed',
            // leave (LEV)
            'leave.attachment.viewed', 'leave.balance.adjusted', 'leave.balance.granted', 'leave.request.approved', 'leave.request.reversed', 'leave.request.submitted', 'leave.type.deactivated', 'leave.type.saved',
            // overtime (OVT)
            'overtime.declined', 'overtime.evidence.viewed', 'overtime.export.downloaded', 'overtime.exported', 'overtime.realized', 'overtime.request.approved', 'overtime.request.reversed', 'overtime.request.submitted', 'overtime.verified',
            // form (FRM)
            'form.assignment.created', 'form.assignment.ended', 'form.draft.created', 'form.draft.discarded', 'form.draft.saved', 'form.field.moved', 'form.field.removed', 'form.field.saved', 'form.template.created', 'form.template.retired', 'form.version.published',
            // work (WRK)
            'work.photo.added', 'work.photo.removed', 'work.photo.viewed', 'work.report.approved', 'work.report.exported', 'work.report.rejected', 'work.report.returned', 'work.report.saved', 'work.report.submitted',
            // kpi (KPI)
            'kpi.assessment.assigned', 'kpi.assessment.cancelled', 'kpi.assessment.reopened', 'kpi.calculated', 'kpi.draft.created', 'kpi.draft.discarded', 'kpi.draft.saved', 'kpi.indicator.removed', 'kpi.indicator.saved', 'kpi.input.saved', 'kpi.result.final', 'kpi.result.rejected', 'kpi.result.returned', 'kpi.result.submitted', 'kpi.target.changed', 'kpi.template.created', 'kpi.template.retired', 'kpi.version.activated',
            // performance (PER)
            'performance.evidence.viewed', 'performance.review.approved', 'performance.review.created', 'performance.review.published', 'performance.review.returned', 'performance.review.reviewed', 'performance.review.revised', 'performance.review.saved', 'performance.review.submitted',
            // recruitment (ATS) dan career (CAR)
            'recruitment.vacancy.cancelled', 'recruitment.vacancy.closed', 'recruitment.vacancy.published', 'recruitment.vacancy.rejected', 'recruitment.vacancy.returned', 'recruitment.vacancy.saved', 'recruitment.vacancy.submitted',
            'career.application.submitted', 'career.application.withdrawn', 'career.cv.downloaded', 'career.profile.saved',
            'recruitment.candidate.moved', 'recruitment.candidate.rejected', 'recruitment.candidate.reopened', 'recruitment.candidate.hired', 'recruitment.interview.scheduled', 'recruitment.interview.recorded', 'recruitment.offer.saved', 'recruitment.offer.submitted', 'recruitment.offer.offered', 'recruitment.offer.returned', 'recruitment.offer.rejected', 'recruitment.offer.accepted', 'recruitment.offer.declined', 'recruitment.stages.saved',
            'assessment.assigned', 'assessment.result.final', 'assessment.result.reopened', 'assessment.result.returned', 'assessment.saved', 'assessment.template.retired', 'assessment.template.saved',
            'contract.document.approved', 'contract.document.cancel', 'contract.document.downloaded', 'contract.document.generated', 'contract.document.rejected', 'contract.document.returned', 'contract.document.send', 'contract.document.sign', 'contract.document.submitted', 'contract.document.terminate', 'contract.evidence.downloaded', 'contract.template.approved', 'contract.template.rejected', 'contract.template.returned', 'contract.template.saved',
            'onboarding.activate', 'onboarding.cancel', 'onboarding.item.done', 'onboarding.item.pending', 'onboarding.item.waived', 'onboarding.opened', 'onboarding.pic', 'onboarding.ready', 'onboarding.requirements.saved', 'onboarding.verify',
            'benefit.enrollment.saved', 'benefit.program.saved',
            'tax.exported', 'tax.period.reviewed', 'tax.profile.saved', 'tax.result.entered', 'tax.rule.activated', 'tax.rule.saved',
            'payroll.adjustment.added', 'payroll.adjustment.removed', 'payroll.bank.exported', 'payroll.payment.recorded', 'payroll.period.approved', 'payroll.period.calculate', 'payroll.period.close', 'payroll.period.created', 'payroll.period.cutoff', 'payroll.period.prepare', 'payroll.period.publish', 'payroll.period.reconcile', 'payroll.period.reopen', 'payroll.period.returned', 'payroll.period.review', 'payroll.period.submit', 'payroll.salary.saved', 'payroll.slip.downloaded', 'payroll.slip.viewed',
            'hlp.category.saved', 'hlp.ticket.created', 'hlp.ticket.replied', 'hlp.ticket.assigned', 'hlp.ticket.resolved', 'hlp.ticket.closed', 'hlp.ticket.reopened', 'hlp.ticket.escalated', 'hlp.ticket.viewed', 'hlp.ticket.exported', 'hlp.attachment.downloaded',
            'dash.exported',
            'rpt.export.requested', 'rpt.export.generated', 'rpt.export.downloaded',
            'reimbursement.category.saved', 'reimbursement.claim.submitted', 'reimbursement.claim.approved', 'reimbursement.claim.rejected', 'reimbursement.claim.returned', 'reimbursement.claim.cancelled', 'reimbursement.claim.queued', 'reimbursement.claim.paid', 'reimbursement.claim.detached', 'reimbursement.claim.reversed', 'reimbursement.evidence.downloaded',
            'asset.saved', 'asset.stock_changed', 'asset.handed_over', 'asset.returned', 'asset.repaired', 'asset.retire', 'asset.incident.downloaded',
            'offboarding.case.submitted', 'offboarding.case.approved', 'offboarding.case.rejected', 'offboarding.case.returned', 'offboarding.case.cancelled', 'offboarding.case.progressed', 'offboarding.access.revoked',
            'training.course.saved', 'training.session.created', 'training.participants.assigned', 'training.result.recorded', 'training.certificate.issued', 'training.certificate.downloaded',
            'client.feedback.submitted', 'client.feedback.responded', 'client.placements.exported',
            'billing.rate.saved', 'billing.invoice.created', 'billing.invoice.edited', 'billing.invoice.reviewed', 'billing.invoice.submitted', 'billing.invoice.approved', 'billing.invoice.returned', 'billing.invoice.issued', 'billing.invoice.paid', 'billing.invoice.void', 'billing.invoice.exported',
            // audit
            'audit.entry.viewed', 'audit.exported', 'audit.reviewed', 'audit.viewed',
        ];
    }

    public static function domain(string $action): string
    {
        return strtok($action, '.') ?: $action;
    }

    public static function isSecurity(string $action): bool
    {
        foreach (self::SECURITY_PREFIXES as $prefix) {
            if (str_starts_with($action, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
