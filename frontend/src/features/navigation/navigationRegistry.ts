export type NavigationItem = {key:string;labelKey:string;href:string;icon:string;permission?:string;implemented:boolean;children?:NavigationItem[]};
export const navigationRegistry: NavigationItem[] = [
  {key:'dashboard',labelKey:'navigation.dashboard',href:'#',icon:'home',implemented:true},
  {key:'school',labelKey:'navigation.school',href:'#school',icon:'school',implemented:true,children:[
    {key:'profile',labelKey:'navigation.schoolProfile',href:'#school/profile',icon:'id-card',permission:'school.profile.view',implemented:true},
    {key:'branches',labelKey:'navigation.branches',href:'#school/branches',icon:'git-branch',permission:'school.branches.view',implemented:true},
    {key:'campuses',labelKey:'navigation.campuses',href:'#school/campuses',icon:'building',permission:'school.campuses.manage',implemented:false},
  ]},
  {key:'people',labelKey:'navigation.people',href:'#people',icon:'users',permission:'school.members.view',implemented:false},
  {key:'administration',labelKey:'navigation.administration',href:'#administration',icon:'settings',implemented:false},
];
