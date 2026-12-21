export type Role = 'director' | 'supplier' | 'mngp';

export type Option = { value: string; label: string };

export type UserSummary = {
    id: number;
    name: string;
    email: string;
    role: Role;
    role_label: string;
    company: string | null;
};

export type StageKind = 'standard' | 'ai_design' | 'production' | 'complete';

export type Stage = {
    id: number;
    name: string;
    description: string | null;
    kind: StageKind;
    responsible_role: Role;
    responsible_label: string;
    requires_approval: boolean;
    target_days: number | null;
    color: string | null;
    position: number;
};

export type ProjectStatus = 'active' | 'on_hold' | 'completed' | 'cancelled';

export type ProjectRow = {
    id: number;
    reference: string;
    name: string;
    status: ProjectStatus;
    status_label: string;
    journey_id: number | null;
    stage: {
        id: number;
        name: string;
        color: string | null;
        kind: StageKind;
        position: number;
    } | null;
    stage_entered_at: string | null;
    stage_due_at: string | null;
    overdue: boolean;
    target_date: string | null;
    created_at: string | null;
    updated_at: string | null;
    creator: string | null;
    members: UserSummary[];
    waiting_on: string[];
    waiting_on_me: boolean;
    thumbnail: string | null;
    ai_status: string;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
    links: { url: string | null; label: string; active: boolean }[];
};

export type FieldType =
    | 'text'
    | 'textarea'
    | 'number'
    | 'currency'
    | 'date'
    | 'select'
    | 'multiselect'
    | 'boolean'
    | 'files'
    | 'claims';

export type BriefField = {
    id?: number;
    key: string;
    label: string;
    type: FieldType;
    help_text: string | null;
    options: string[];
    media_category: string | null;
    required: boolean;
    director_only: boolean;
};

export type AttachmentSummary = {
    id: number;
    name: string;
    mime_type: string;
    size: number;
    is_image: boolean;
    url: string;
    uploaded_at: string | null;
};

export type BriefItem = {
    key: string;
    label: string;
    type: FieldType;
    director_only: boolean;
    value: unknown;
    display: string;
    files?: AttachmentSummary[];
    assets?: { id: number; name: string; url: string; approved: boolean }[];
};

export type ClaimAsset = {
    id: number;
    name: string;
    category: string;
    category_label: string;
    url: string;
};

export type ConceptStatus =
    | 'rendering'
    | 'ready'
    | 'approved'
    | 'rejected'
    | 'failed';

export type Concept = {
    id: number;
    root_id: number;
    parent_id: number | null;
    version: number;
    title: string;
    summary: string | null;
    direction: {
        pack?: {
            format?: string;
            description?: string;
            label_width_mm?: number;
            label_height_mm?: number;
        };
        palette?: { name: string; hex: string }[];
        typography?: string | null;
        layout?: string | null;
        imagery?: string | null;
    } | null;
    status: ConceptStatus;
    /** How far the AI has got drawing this concept, 0-100. */
    progress: number;
    error: string | null;
    label_url: string | null;
    mockup_url: string | null;
    approved_at: string | null;
    approver: string | null;
    created_at: string | null;
};

export type AiMessage = {
    id: number;
    concept_id: number | null;
    result_concept_id: number | null;
    role: 'user' | 'assistant';
    content: string;
    status: 'pending' | 'complete' | 'failed';
    user: string | null;
    created_at: string | null;
};

export type PrintSpec = {
    summary?: string;
    trim_width_mm?: number;
    trim_height_mm?: number;
    bleed_mm?: number;
    safe_area_mm?: number;
    substrate?: string;
    print_process?: string;
    finishes?: string[];
    colours?: { name: string; reference: string; usage: string }[];
    barcode?: string;
    mandatory_copy?: string[];
    artwork_checklist?: string[];
    assumptions?: string[];
};

export type ProductionDoc = {
    id: number;
    concept_id: number | null;
    status: 'generating' | 'ready' | 'failed';
    error: string | null;
    print_spec: PrintSpec | null;
    cutter_guide_url: string | null;
    created_at: string | null;
};

export type Generation = {
    /** waiting: queued; planning: choosing directions; drawing: drawing every concept at once. */
    step: 'waiting' | 'planning' | 'drawing';
    percent: number;
    plan_percent: number;
    ready: number;
    total: number;
    concept_ids: number[];
    started_at: string | null;
};

export type Studio = {
    ai_status: string;
    ai_error: string | null;
    busy: boolean;
    pending_message: boolean;
    demo_mode: boolean;
    /** Why the design AI can't run at all, e.g. no API key. */
    setup_problem: string | null;
    /** Work is queued but no queue worker has picked it up. */
    queue_stalled: boolean;
    /** Progress of the set of concepts being generated now, if any. */
    generation: Generation | null;
    concepts: Concept[];
    messages: AiMessage[];
    production: ProductionDoc[];
};
