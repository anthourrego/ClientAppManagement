import { createContext, useContext, useEffect, useId, useRef, useState } from 'react';
import { formControlClassName, formErrorClassName } from './formStyles';

const ValidationContext = createContext(null);

function isValidatableField(element) {
    return (element instanceof HTMLInputElement || element instanceof HTMLSelectElement || element instanceof HTMLTextAreaElement)
        && element.name && element.willValidate;
}

function validationMessage(field) {
    const validity = field.validity;

    if (validity.valueMissing) return 'Este campo es obligatorio.';
    if (validity.typeMismatch && field.type === 'email') return 'Introduce un correo electrónico válido.';
    if (validity.tooShort) return `Introduce al menos ${field.minLength} caracteres.`;
    if (validity.tooLong) return `Introduce como máximo ${field.maxLength} caracteres.`;
    if (validity.rangeUnderflow) return `El valor mínimo es ${field.min}.`;
    if (validity.rangeOverflow) return `El valor máximo es ${field.max}.`;
    if (validity.stepMismatch) return 'Introduce un valor válido.';
    if (validity.badInput) return 'Introduce un valor válido.';

    return field.validationMessage;
}

export default function ValidatedForm({ form, onSubmit, children, ...props }) {
    const [localErrors, setLocalErrors] = useState({});
    const formElement = useRef(null);
    const prefix = useId();
    const errors = { ...form.errors, ...localErrors };

    useEffect(() => {
        const fields = [...formElement.current.elements].filter(isValidatableField);
        setLocalErrors((current) => {
            const names = Object.keys(current);
            if (!names.length) return current;

            const next = Object.fromEntries(fields
                .filter((field) => field.name in current && !field.validity.valid)
                .map((field) => [field.name, validationMessage(field)]));

            return names.length === Object.keys(next).length && names.every((name) => current[name] === next[name])
                ? current
                : next;
        });
    }, [form.data]);

    function submit(event) {
        event.preventDefault();
        const fields = [...event.currentTarget.elements].filter(isValidatableField);
        const invalid = fields.filter((field) => !field.validity.valid);
        setLocalErrors(Object.fromEntries(invalid.map((field) => [field.name, validationMessage(field)])));

        if (invalid.length) {
            invalid[0].focus();
            return;
        }

        onSubmit(event);
    }

    return <ValidationContext.Provider value={{ errors, prefix }}>
        <form {...props} ref={formElement} noValidate onSubmit={submit}>{children}</form>
    </ValidationContext.Provider>;
}

export function ValidatedControl({ as: Element = 'input', name, className = formControlClassName, ...props }) {
    const { errors, prefix } = useContext(ValidationContext);
    const error = errors[name];
    const describedBy = [props['aria-describedby'], error ? `${prefix}-${name}-error` : null].filter(Boolean).join(' ') || undefined;

    return <Element {...props} name={name} className={className} aria-invalid={error ? true : undefined} aria-describedby={describedBy} />;
}

export function ValidationError({ name }) {
    const { errors, prefix } = useContext(ValidationContext);
    return errors[name] ? <p id={`${prefix}-${name}-error`} className={formErrorClassName} role="alert">{errors[name]}</p> : null;
}
