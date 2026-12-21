import {getAuth} from "./mysql-auth.js";
import {getDatabase} from "./mysql-db.js";
export const auth=getAuth();
export const db=getDatabase();
