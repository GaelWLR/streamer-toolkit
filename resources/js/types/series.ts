export type ColorRoles = Record<string, string>;

export type FontRoles = Record<string, string>;

export type LayoutOption = {
    slug: string;
    width: number;
    height: number;
    colorRoles: string[];
    fontRoles: string[];
};

export type FontOption = {
    key: string;
    name: string;
};

export type Series = {
    id: number;
    name: string;
    title: string;
    layout_slug: string;
    color_roles: ColorRoles;
    font_roles: FontRoles;
    video_title_template: string | null;
    video_description_template: string | null;
    episodes_count?: number;
};

export type Episode = {
    id: number;
    number: string;
    background_url: string | null;
};

export type RenderStatus =
    'pending' | 'done' | 'failed' | 'stale' | 'stalled' | 'missing';

export type EpisodeStatus = {
    id: number;
    number: string;
    status: RenderStatus;
    error: string | null;
    download_url: string | null;
};
