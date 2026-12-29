export type Role = 'member' | 'admin';
export type Session = { name: string; role: Role; membershipActive?: boolean; isSuper?: boolean; permissions?: string[] };
export type Country = { code: string; name: string; callingCodes: string[] };
