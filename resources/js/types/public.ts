export interface ErrorPageProps {
    status: 403 | 404;
    requestedPath: string;
    isAuthenticated: boolean;
    userRoleLabel: string | null;
    dashboardUrl: string;
    loginUrl: string;
    homeUrl: string;
    logoUrl: string;
    message: string;
}
