import { createContext } from "react";

export const AuthContext = createContext<{ status: "unknown" } | null>(null);
