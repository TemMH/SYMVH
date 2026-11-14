export const reportCategories = [
    { value: 'sexual_content', label: 'Sexual content' },
    { value: 'violent_scenes', label: 'Violent or disturbing content' },
    { value: 'hate', label: 'Hate or intolerance' },
    { value: 'harassment', label: 'Harassment or bullying' },
    { value: 'dangerous_acts', label: 'Harmful or dangerous acts' },
    { value: 'self_harm_eating_disorders', label: 'Suicide, self-harm or eating disorders' },
    { value: 'misinformation', label: 'Misinformation' },
    { value: 'child_abuse', label: 'Child abuse' },
    { value: 'terrorism', label: 'Promotion of terrorism' },
    { value: 'spam', label: 'Spam or misleading content' },
    { value: 'illegal_content', label: 'Illegal content' },
]

const legacyLabels = { violence: 'Violent or dangerous content', other: 'Other' }

export function reportCategoryLabel(value) {
    return reportCategories.find(category => category.value === value)?.label ?? legacyLabels[value] ?? value
}
