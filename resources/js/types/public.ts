export interface Mitra {
    name: string;
    city: string;
    logo: string | null;
    wa: string | null;
    phoneDisplay: string;
    phoneHref: string;
    email: string;
    address: string;
    hours: string;
}

export interface PublicPageProps {
    active: 'home' | 'about' | 'features';
    seoTitle: string;
    seo: {
        title: string;
        description: string;
        keywords: string;
        canonical: string;
        robots: string;
        schema: Record<string, unknown>;
        includeDisplayFonts?: boolean;
        bodyClass: string;
        ogImage: string;
        ogImageAlt: string;
    };
    mitra: Mitra;
}

export interface WelcomeProps extends PublicPageProps {
    hero: {
        image: string | null;
        mobile: string | null;
        thumbnail: string | null;
        title: string;
        tagline: string;
    };
    stats: [string, string, string, string][];
    profile: [string, string][];
    groups: [string, string, string][];
    packages: [string, string, number, string[]][];
    menu: {
        name: string;
        note: string;
        price: string;
        img: string;
        r: number;
    }[];
    menuBackground: string | null;
    teamImage: string | null;
    roles: { label: string; photo: string | null; icon: string }[];
}

export interface AboutProps extends PublicPageProps {
    faqs: { q: string; a: string }[];
}

export interface FeaturesProps extends PublicPageProps {
    modules: { title: string; desc: string }[];
}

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
