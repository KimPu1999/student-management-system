export type FormDataValue = string | File;
export type FormPayload = Record<string, FormDataValue | FormDataValue[]>;

/** Convert a valid FormData collection without dropping repeated fields. */
export function formDataToObject(data: FormData): FormPayload {
  const payload: FormPayload = {};
  data.forEach((value, key) => {
    const previous = payload[key];
    if (previous === undefined) payload[key] = value;
    else payload[key] = Array.isArray(previous) ? [...previous, value] : [previous, value];
  });
  return payload;
}

/** Capture and validate the form before any asynchronous work begins. */
export function formToObject(form: HTMLFormElement): FormPayload {
  if (!(form instanceof HTMLFormElement)) throw new TypeError('Expected an HTMLFormElement.');
  return formDataToObject(new FormData(form));
}
