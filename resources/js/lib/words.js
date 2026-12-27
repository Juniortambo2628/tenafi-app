/** A person's full name, or '' (the server sends first and last names apart). */
export const fullName = (person) => [person?.first_name, person?.last_name].filter(Boolean).join(' ');

/** A stored word as people read it: "vacation_rental" is "Vacation rental". */
export const sentence = (word) => {
    const words = String(word ?? '').replaceAll('_', ' ');
    return words.charAt(0).toUpperCase() + words.slice(1);
};
