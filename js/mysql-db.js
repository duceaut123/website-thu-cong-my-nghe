export function getDatabase(){return window.thucongvietDB;}
export function ref(db,path){return db.ref(path);}
export async function get(r){return r.once('value');}
export async function set(r,val){return r.set(val);}
export async function update(r,val){return r.update(val);}
export async function remove(r){return r.remove();}
export function push(r,data){return r.push(data);}
export function onValue(r,cb){return r.on('value',cb);}
export function query(r,...xs){return xs.reduce((a,f)=>f(a),r);}
export function orderByChild(k){return r=>r.orderByChild(k);}
export function equalTo(v){return r=>r.equalTo(v);}
export function limitToLast(n){return r=>r.limitToLast(n);}
export function child(r,k){return r.child(k);}
export const serverTimestamp=()=>Date.now();
