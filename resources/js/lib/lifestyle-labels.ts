export const OTHER_OPTION_SENTINEL = '__other__';

export const WORK_SCHEDULE_OPTIONS = [
    { value: 'always_at_home', label: 'Always at home' },
    { value: 'frequently_at_home', label: 'Frequently at home' },
    { value: 'travel_sometimes', label: 'I travel sometimes' },
    { value: 'travel_a_lot', label: 'I travel a lot' },
    { value: 'others', label: 'Others' },
] as const;

export const LEGACY_WORK_SCHEDULE_MAP: Record<string, string> = {
    wfh: 'always_at_home',
    office: 'frequently_at_home',
    shifting: 'travel_sometimes',
    student: 'frequently_at_home',
};

export function normalizeWorkSchedule(schedule?: string | null): string {
    if (!schedule) {
        return 'frequently_at_home';
    }
    if (WORK_SCHEDULE_OPTIONS.some((opt) => opt.value === schedule)) {
        return schedule;
    }
    return LEGACY_WORK_SCHEDULE_MAP[schedule] ?? 'frequently_at_home';
}

export function formatWorkSchedule(schedule?: string | null, otherText?: string | null): string {
    if (!schedule) {
        return 'N/A';
    }

    const match = WORK_SCHEDULE_OPTIONS.find((opt) => opt.value === schedule);
    if (match) {
        if (schedule === 'others' && otherText?.trim()) {
            return `Others: ${otherText.trim()}`;
        }
        return match.label;
    }

    const legacyLabels: Record<string, string> = {
        wfh: 'Work / Stay at home',
        office: 'Office hours (8am - 5pm)',
        shifting: 'Shifting / irregular hours',
        student: 'Student',
    };

    return legacyLabels[schedule] ?? schedule.replace(/_/g, ' ');
}

export const PET_OWNERSHIP_HISTORY_OPTIONS = [
    { value: 'currently_have', label: 'Currently have pet(s)' },
    { value: 'had_before', label: 'Had pet(s) before' },
    { value: 'never', label: 'Never owned a pet (First-time adopter)' },
] as const;

export function formatPetOwnershipHistory(value?: string | null): string {
    if (!value) {
        return '—';
    }

    const match = PET_OWNERSHIP_HISTORY_OPTIONS.find((opt) => opt.value === value);

    if (match) {
        return match.label;
    }

    const formatted = value.replace(/_/g, ' ').trim();

    return formatted.charAt(0).toUpperCase() + formatted.slice(1);
}

export const PREVIOUS_PET_HISTORY_OPTIONS = [
    'Still living happily with me / my family',
    'Passed away due to old age / natural causes',
    'Passed away due to illness or accident',
    'Rehomed to a trusted family member or friend',
    'Left with family when I moved',
    'Lost / ran away',
] as const;

export const ADOPTION_REASON_OPTIONS = [
    { value: 'Companionship', label: 'Companionship' },
    { value: 'For family/children', label: 'For family / children' },
    { value: 'Emotional Support', label: 'Emotional Support' },
    { value: 'To rescue/give a shelter pet a home', label: 'To rescue / give a shelter pet a home' },
    { value: 'Companion for existing pet', label: 'Companion for an existing pet' },
    { value: 'For security/guard', label: 'For security / guard' },
    { value: 'Other', label: 'Other' },
] as const;

export const OCCUPATION_OPTIONS = [
    'Student',
    'Teacher / Educator',
    'Healthcare Worker (Nurse / Doctor / Allied Health)',
    'Government Employee',
    'Private / Office Employee',
    'BPO / Call Center Agent',
    'IT / Software Professional',
    'Engineer / Architect',
    'Business Owner / Entrepreneur',
    'Freelancer / Self-Employed',
    'OFW / Seafarer',
    'Homemaker / Stay-at-Home',
    'Retired',
    'Unemployed',
] as const;

export const HOUSEHOLD_SIZE_OPTIONS = [
    { value: 1, label: '1 person (Living alone)' },
    { value: 2, label: '2 people' },
    { value: 3, label: '3 people' },
    { value: 4, label: '4 people' },
    { value: 5, label: '5 people' },
    { value: 6, label: '6 people' },
    { value: 7, label: '7 people' },
    { value: 8, label: '8 people' },
    { value: 9, label: '9 people' },
    { value: 10, label: '10 or more people' },
] as const;
