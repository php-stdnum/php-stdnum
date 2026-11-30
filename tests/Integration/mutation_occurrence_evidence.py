# SPDX-License-Identifier: MIT
"""Validate distinct source occurrences which Pest renders to one native identifier."""
import hashlib
import json
from pathlib import Path
import re

ID = re.compile(r"[0-9a-f]{16}\Z")
SHA = re.compile(r"[0-9a-f]{64}\Z")
FIELDS = ("occurrence_authority", "occurrence_authority_sha256", "occurrences")

def require(value, message):
    if not value:
        raise ValueError(message)

def fingerprint(raw):
    return hashlib.sha256(raw).hexdigest()

def unique(pairs):
    result = {}
    for key, value in pairs:
        require(key not in result, "Duplicate occurrence authority key")
        result[key] = value
    return result

def occurrence_id(native_id, source_sha256, offset):
    raw = "\0".join(("stdnum-pest-occurrence-v1", native_id, source_sha256, str(offset)))
    return fingerprint(raw.encode("ascii"))[:16]

def verify_descriptor(descriptor, rows, mapping, binding, subject=None, *, measured_ids=None):
    """Return an ID-indexed occurrence table only after full descriptor/population reconciliation."""
    all_ids = set(measured_ids) if measured_ids is not None else {row[0] for row in rows}
    require(isinstance(descriptor,dict) and descriptor["schema"]=="stdnum-pest-occurrences-v1"
            and descriptor["lane"]==binding["lane"] and descriptor["source_sha256"]==binding["source_sha256"]
            and type(descriptor["population"]) is int and descriptor["population"]==len(all_ids)
            and all(SHA.fullmatch(descriptor[k]) for k in ("basis_sha256","order_sha256","source_sha256")),
            "Foreign source or native order in occurrence descriptor")
    aliases=descriptor["aliases"]
    require(isinstance(aliases,dict) and isinstance(mapping,dict),"Missing native alias authority")
    by_id={row[0]:row for row in rows}
    require(len(by_id)==len(rows),"Duplicate qualified occurrence ID")
    expected={};positions=set();locations=set()
    for native,alias in aliases.items():
        path=Path(alias["path"])
        require(ID.fullmatch(native) and native not in all_ids and not path.is_absolute() and path.parts[:1]==("src",)
                and ".." not in path.parts and str(path)==alias["path"] and type(alias["start"]) is int
                and type(alias["end"]) is int and 0<alias["start"]<=alias["end"] and
                all(SHA.fullmatch(alias[k]) for k in ("original_sha256","render_sha256","diff_sha256"))
                and alias["render_sha256"]!=alias["original_sha256"] and isinstance(alias["token"],str) and alias["token"],
                "Malformed or colliding native source occurrence")
        token=alias["token"].encode()
        origin=None
        if subject is not None:
            file=subject/path
            require(file.resolve(strict=True)==file and file.is_file(),"Indirect occurrence source")
            origin=file.read_bytes()
            require(fingerprint(origin)==alias["original_sha256"],"Changed original occurrence source")
        last_offset=-1;last_rank=0
        require(isinstance(alias["positions"],list) and len(alias["positions"])>=2,"A singleton cannot bypass native identity")
        for point in alias["positions"]:
            require(isinstance(point,list) and len(point)==2 and all(type(n) is int for n in point),"Malformed source coordinate")
            rank,offset=point
            require(last_rank<rank<=len(all_ids) and rank not in positions and last_offset<offset
                    and (native,offset) not in locations,"Repeated or unordered source coordinate")
            if origin is not None:
                require(origin[offset:offset+len(token)]==token and origin[:offset].count(b"\n")+1==alias["start"],
                        "Native occurrence does not address its enrolled source token")
            mid=occurrence_id(native,alias["original_sha256"],offset)
            require(mid in all_ids and mid not in expected and mid not in aliases
                    and by_id.get(mid)==[mid,alias["path"],alias["mutator"],alias["original_sha256"],alias["render_sha256"],alias["start"],alias["end"]],
                    "Qualified occurrence differs from complete generation or collides")
            positions.add(rank);locations.add((native,offset));expected[mid]=[native,rank,offset]
            last_offset=offset;last_rank=rank
    require(mapping==expected,"Missing, substituted or additional occurrence assignments")
    return expected

def read_proof(generation,identity,work,binding,source):
    material=identity.get("occurrence_transport")
    capture=identity.get("occurrence_capture")
    if not material and not capture:
        require(not any(k in generation for k in FIELDS),"Unbound occurrence fields on a legacy native run")
        return None
    resource=work/"mutation-resources";config=resource/"generation-config.json"
    require(config==config.resolve(strict=True),"Indirect native occurrence configuration")
    config_bytes = config.read_bytes()
    require(fingerprint(config_bytes)==identity['generation']['configuration_sha256'], 'Changed native occurrence configuration')
    cfg=json.loads(config_bytes,object_pairs_hook=unique)
    require(cfg['mode']==generation['mode'] and cfg['receipt']==str(resource/'generation-selection.json') and
            all(v==binding.get(k) for k,v in cfg['binding'].items() if k!='worker_timeout_seconds'),
            'Unexpected native occurrence run or source binding')
    if capture:
        from mutation_generation import capture_material, verify_generation_cache
        verify_generation_cache(resource)
        authority=resource/'occurrences.json'
        require(not material and cfg.get('occurrence_capture')=={**capture,'path':str(authority)}
                and cfg['binding']['lane']=='2' and capture==capture_material(source) and
                fingerprint((resource/'OccurrenceMutationGenerator.php').read_bytes())==capture['private_generator_sha256'],
                'Substituted source-coordinate capture')
    else:
        authority=Path(cfg["occurrence_authority_path"])
    require(authority.is_absolute() and authority==authority.resolve(strict=True) and authority.is_file()
            and authority.stat().st_size<=16*1024*1024,"Missing bounded independently enrolled occurrence descriptor")
    raw=authority.read_bytes();fp=fingerprint(raw);descriptor=json.loads(raw,object_pairs_hook=unique)
    require(fp==generation["occurrence_authority_sha256"] and descriptor==generation["occurrence_authority"],
            'Original occurrence descriptor differs from generation')
    if capture:
        require(descriptor['basis_sha256']==capture['private_generator_sha256'], 'Changed originating parser')
    else:
        require(fp==material["authority_sha256"]==cfg["occurrence_authority_sha256"] and
                descriptor==cfg["occurrence_authority"] and
                set(material)=={"authority_sha256","selector_sha256","observer_sha256","transport_sha256"}
                and all(SHA.fullmatch(v) for v in material.values()),"Native occurrence authority is not bound to the original execution")
    verify_descriptor(descriptor,generation["population"],generation["occurrences"],binding,source)
    return {"authority_text":raw.decode("utf8"),"authority_sha256":fp,"occurrences":generation["occurrences"]}

def validate_archived(proof,rows,binding):
    if proof is None:
        return {}
    require(set(proof)=={"authority_text","authority_sha256","occurrences"} and
            fingerprint(proof["authority_text"].encode())==proof["authority_sha256"],"Changed original occurrence descriptor in certificate")
    doc=json.loads(proof["authority_text"],object_pairs_hook=unique)
    return verify_descriptor(doc,rows,proof["occurrences"],binding)

def check_record(row,mid,aliases,proof):
    if mid not in aliases:
        require("native_id" not in row,"Ordinary native ID was remapped")
        return None
    native,rank,offset=aliases[mid]
    authority=json.loads(proof["authority_text"],object_pairs_hook=unique)["aliases"][native]
    require(row.get("native_id")==native and fingerprint(row["diff"].encode())==authority["diff_sha256"],
            "Wrong native ID or source diff for occurrence observation")
    return {"native_id":native,"generated_index":rank,"source_offset":offset}

def portable_key(base,mid,aliases):
    return (*base,("source-occurrence",aliases[mid][0],aliases[mid][2])) if mid in aliases else base


def verify_scheduled_report(proof, source, source_sha, observed):
    """Recheck the compact occurrence table against ALL IDs and the actual tracked source."""
    require(isinstance(proof,dict) and set(proof)=={'authority_text','authority_sha256','occurrences'} and
            fingerprint(proof['authority_text'].encode())==proof['authority_sha256'], 'Missing or substituted scheduled occurrence proof')
    descriptor = json.loads(proof['authority_text'],object_pairs_hook=unique)
    rows = []
    for mid,(native,_,_) in proof['occurrences'].items():
        alias = descriptor['aliases'][native]
        require(observed.get(mid)==(alias['path'],alias['mutator']), 'Scheduled occurrence is absent from its native source or mutator')
        rows.append([mid,alias['path'],alias['mutator'],alias['original_sha256'],alias['render_sha256'],alias['start'],alias['end']])
    return verify_descriptor(descriptor,rows,proof['occurrences'],{'lane':'2','source_sha256':source_sha},source,measured_ids=observed)
