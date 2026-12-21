const a=()=>window.firebase.auth();export function getAuth(){return a();}
export async function createUserWithEmailAndPassword(auth,email,password){return auth.createUserWithEmailAndPassword(email,password);}
export async function signInWithEmailAndPassword(auth,email,password){return auth.signInWithEmailAndPassword(email,password);}
export async function signOut(auth){return auth.signOut();}
export function onAuthStateChanged(auth,cb){return auth.onAuthStateChanged(cb);}
