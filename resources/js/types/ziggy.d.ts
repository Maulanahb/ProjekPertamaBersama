export type RouteParam =
    | string
    | number
    | boolean
    | null
    | undefined
    | { id: string | number };

export type RouteParams =
    | RouteParam
    | RouteParam[]
    | Record<string, RouteParam>;

export interface ZiggyRouteHelper {
    (name: string, params?: RouteParams, absolute?: boolean): string;
    (): {
        current: (name?: string, params?: RouteParams) => string | boolean;
        has: (name: string) => boolean;
    };
}

declare global {
    const route: ZiggyRouteHelper;

    interface Window {
        route: ZiggyRouteHelper;
    }
}
