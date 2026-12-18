import { createRoot } from "react-dom/client";
import "@fontsource-variable/cairo";
import "./core/theme/index.css";
import { App } from "./App";
createRoot(document.getElementById("root")!).render(<App />);
