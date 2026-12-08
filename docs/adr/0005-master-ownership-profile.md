# ADR 0005 — Perfil de titularidad general de masters

Fecha: 7 de diciembre de 2026, America/Bogota.
Estado: decisiones adoptadas e integradas mediante PR #24; R1-B.1 integrado mediante PR #25; R1-B.2 integrado mediante PR #26, main 081d2d7; operación O0/O1 pendiente.

## Contexto

[R1-A](../implementation/r1-composition-ownership.md) está integrado mediante
[PR #23](https://github.com/san7imo/ascanio-plataform/pull/23), main a681539,
con CI PHP 8.3/8.4 aprobado (313 pruebas / 6156 aserciones). Cubre titularidad
general de composiciones. [C2](../implementation/c2-recordings-artists.md) aporta
Recording y créditos de grabación, sin titularidad derivada de esos créditos.

El titular eligió como siguiente caso **titularidad de masters** y respondió
expresamente:

1. Los porcentajes se expresan sobre el total del master/Recording: base 100%.
2. Territorio y vigencia se indican por expediente, sin valores automáticos.
3. Se exige evidencia documental exacta y revisión por un operador distinto de
   quienes prepararon o editaron la versión.
4. Confirmación y activación son operaciones separadas, con capacidades actuales
   y MFA nuevo para cada una.
5. La firma no es obligatoria por defecto; las exigencias de cada fuente siguen
   siendo bloqueantes y no pueden descartarse automáticamente.

## Decisión

R1-B representa **titularidad general de una Recording concreta**. No crea otro
agregado Master paralelo a Recording. El perfil se identificará y versionará
como master_general_v1, con base whole_master de 100.000000 establecida por
servidor y titulares TenantParty locales elegidos expresamente.

Porcentajes son cadenas decimales exactas de hasta seis decimales, NUMERIC(9,6),
rango 0–100. Null significa desconocido. Borradores vacíos, parciales o
sobreasignados se conservan con bloqueos; no se completan ni normalizan cuotas.
Una versión completa exige suma exacta 100% para el territorio y periodo declarados.

Un productor, intérprete, ingeniero, integrante de ArtistProfile o compositor no
adquiere titularidad por su crédito. El owner del workspace custodia el expediente;
ese gobierno no lo convierte en titular. Participación en ingresos, royalties,
autoría, administración, cobro y facultad de representación siguen separados.

La titularidad de Work y la de Recording son independientes, incluso cuando
están vinculadas N:M. Un master no hereda las participaciones de su composición,
y la composición no recibe las de sus grabaciones. Incluir o repetir una
Recording en Releases no multiplica ni modifica su titularidad. Coincidencia de
ISRC, título o nombre no fusiona recursos, tenants, cuentas o intereses.

Recording puede tener metadata incompleta y no tener Work, Release, ISRC o archivo
de audio. El expediente necesita una Recording local real y evidencia documental
para confirmar/activar; no exige subir audio o inventar identificadores. Activar
Rights no publica la Recording ni cambia su estado de metadata C2.

## Revisión, evidencia y límites

Confirmación significa revisión documental interna de una versión exacta congelada;
activación habilita su uso interno para el alcance/vigencia declarados. No son
firma, cesión, registro externo, distribución o certificación de validez jurídica.

El creador y todos los editores de esa versión quedan excluidos de confirmar o
activar, aunque administren roles o sean owners. El mismo revisor elegible puede
confirmar y activar con un código MFA nuevo por operación; no se exige una tercera
persona. Distinguir cuentas User es el control técnico; la organización debe
asignar personas realmente distintas, sin cuentas dobles para autoaprobación.

Fuentes son DocumentVersions privadas exactas del mismo tenant. Confirmar y activar
revalidan lectura/descarga, scan clean, bytes/checksum y condiciones expresas.
Una condición pendiente bloquea; una condición declarada obligatoria no admite
no aplicable. Revisión interna no elimina una firma o facultad exigida por la
fuente ni verifica globalmente una TenantParty.

Se reutilizan catálogo territorial canónico e intervalos civiles inclusivos
concretados en R1-A.1: mundial y fin abierto requieren elección expresa, sin
fechas automáticas. No se activan versiones futuras antes de su inicio, vencidas,
incompletas o con conflictos. Solapamiento se evalúa por Recording/perfil/base,
territorio y periodo, independientemente de la titularidad de sus Works.

Correcciones preparan una nueva versión enlazada a la congelada, conservando
historia y la activación anterior. No recortan vigencias, archivan prematuramente
ni resuelven controversias por última escritura. Un reemplazo solapado permanece
bloqueado hasta contar con una resolución expresa admisible.

## Alcance y sustituciones

**No sustituye ADR 0001, ADR 0002, ADR 0003 ni ADR 0004.** Añade un segundo perfil
Rights con decisiones propias; conserva composición/master separados, custodia
por tenant, FKs tipadas, mínimos de identidad, acceso por capacidades y Documents
local privado. No amplía la visibilidad de grants existentes ni abre colaboración
externa de derechos antes de su paquete.

No autoriza todos los perfiles R1, R2/R3, firma, contratos, CWR, royalties o pagos.
CWR sigue siendo registro de composiciones, no de masters. No exige proveedor
externo o cambios de hosting/storage. O0/O1 y cargas reales permanecen pendientes;
la validación de implementación usará evidencia sintética solo en tests aislados.

[R1-B](../implementation/r1-master-ownership.md) concreta entregas y aceptación.
Este ADR registra decisiones: no crea código, tablas, permisos o participaciones
persistidas de master. La [entrega R1-B.1](../implementation/r1-b1-master-ownership-drafts.md) registra la implementación y sus propias pruebas.
