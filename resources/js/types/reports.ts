export interface ReportCard {
    icon: string;
    title: string;
    description: string;
    routeName: string;
    button: string;
}

export interface ReportHubProps {
    title: string;
    eyebrow: string;
    reports: ReportCard[];
    fromDate: string;
    toDate: string;
}
