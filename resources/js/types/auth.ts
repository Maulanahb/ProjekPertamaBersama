export interface GoogleAlert {
    email: string | null;
    name: string | null;
    message: string;
    has_pending_request: boolean;
}

export interface LoginPageProps {
    canResetPassword: boolean;
    status: string | null;
    googleAlert: GoogleAlert | null;
    googleError: string | null;
}

export interface TwoFactorChallengeProps {
    maskedEmail: string;
}

export interface AccountRequestRoleOption {
    value: string;
    label: string;
}

export interface AccountRequestPageProps {
    prefilledName: string;
    prefilledEmail: string;
    roles: AccountRequestRoleOption[];
    status: string | null;
}

export interface ForgotPasswordPageProps {
    status: string | null;
}

export interface ResetPasswordPageProps {
    token: string;
    email: string;
}

export interface VerifyEmailPageProps {
    status: string | null;
}

export interface ProfileUser {
    name: string;
    email: string;
    role: string;
    roleLabel: string;
    emailVerified: boolean;
    mustVerifyEmail: boolean;
    canDeleteAccount: boolean;
    canViewUsers: boolean;
}

export interface TwoFactorState {
    canUse: boolean;
    enabled: boolean;
    pending: boolean;
    confirmedAtFormatted: string | null;
    formattedSecret: string | null;
    provisioningUri: string | null;
    remainingRecoveryCodes: number;
    status: string | null;
    recoveryCodes: string[];
}

export interface ProfileEditPageProps {
    profileUser: ProfileUser;
    status: string | null;
    twoFactor: TwoFactorState;
}
