import { useState, type InputHTMLAttributes } from 'react';
import { Eye, EyeOff } from 'lucide-react';

/** Champ mot de passe avec bouton « afficher / masquer ». */
export default function PasswordInput(props: Omit<InputHTMLAttributes<HTMLInputElement>, 'type'>) {
  const [show, setShow] = useState(false);
  return <span className="pw-wrap"><input {...props} type={show ? 'text' : 'password'} />
    <button type="button" className="pw-eye" onClick={() => setShow(s => !s)} aria-label={show ? 'Masquer le mot de passe' : 'Afficher le mot de passe'} aria-pressed={show}>{show ? <EyeOff size={17} /> : <Eye size={17} />}</button></span>;
}
