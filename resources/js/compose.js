/* Joins parts into one object of state. Later parts win, and getters
   survive: a spread would read each of them once and keep the answer. */
export const compose = (...parts) => Object.defineProperties({}, Object.assign({}, ...parts.map(Object.getOwnPropertyDescriptors)));
